<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\Vision\Provider;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Configuration\PhpExtensionAvailability;
use FGTCLB\A11yByDefault\Exception\RateLimitedException;
use FGTCLB\A11yByDefault\Exception\VisionAnswerTruncatedException;
use FGTCLB\A11yByDefault\Exception\VisionRefusedException;
use FGTCLB\A11yByDefault\Exception\VisionRequestFailedException;
use FGTCLB\A11yByDefault\Exception\VisionResponseInvalidException;
use FGTCLB\A11yByDefault\Vision\Provider\AnthropicProvider;
use FGTCLB\A11yByDefault\Vision\VisionResponseDecoder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class AnthropicProviderTest extends UnitTestCase
{
    /**
     * @param array<string, mixed> $config
     */
    private function toggles(array $config): FeatureToggles
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->with('a11y_by_default')->willReturn($config);

        return new FeatureToggles($extensionConfiguration, $this->createStub(PhpExtensionAvailability::class));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function provider(RequestFactory $requestFactory, array $config = ['anthropicApiKey' => 'sk-ant-test']): AnthropicProvider
    {
        return new AnthropicProvider($requestFactory, $this->toggles($config), new VisionResponseDecoder());
    }

    /**
     * @param array<mixed> $body
     */
    private function jsonResponse(array $body): Response
    {
        $response = new Response();
        $response->getBody()->write(json_encode($body, JSON_THROW_ON_ERROR));

        return $response;
    }

    private function requestFactoryAnswering(ResponseInterface $response): RequestFactory
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->method('request')->willReturn($response);

        return $requestFactory;
    }

    /**
     * 529 is not a registered HTTP status, so the PSR-7 response of TYPO3 refuses it; a stub stands in.
     */
    private function overloadedResponse(): ResponseInterface
    {
        $body = $this->createStub(StreamInterface::class);
        $body->method('__toString')->willReturn('{"error": {"type": "overloaded_error"}}');
        $response = $this->createStub(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(529);
        $response->method('getBody')->willReturn($body);
        $response->method('getHeaderLine')->willReturn('');

        return $response;
    }

    #[Test]
    public function isAvailableOnlyWithAnApiKey(): void
    {
        $requestFactory = $this->createStub(RequestFactory::class);

        $this->assertFalse($this->provider($requestFactory, [])->isAvailable());
        $this->assertTrue($this->provider($requestFactory)->isAvailable());
        $this->assertSame('anthropic', $this->provider($requestFactory)->getProviderName());
    }

    #[Test]
    public function isUsableWithoutASavedExtensionConfiguration(): void
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')
            ->willThrowException(new ExtensionConfigurationExtensionNotConfiguredException('not configured', 1797253435));
        $provider = new AnthropicProvider(
            $this->createStub(RequestFactory::class),
            new FeatureToggles($extensionConfiguration, $this->createStub(PhpExtensionAvailability::class)),
            new VisionResponseDecoder(),
        );

        $this->assertFalse($provider->isAvailable());
    }

    /**
     * The exact body of the alt text request on the default model: low effort so the thinking of the model does not
     * eat the token budget, a generous ceiling, and neither temperature nor a forced tool_choice, which current
     * Anthropic models answer with HTTP 400.
     */
    #[Test]
    public function describeImageSendsTheRequestBodyOfTheDefaultModel(): void
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects($this->once())
            ->method('request')
            ->with(
                'https://api.anthropic.com/v1/messages',
                'POST',
                $this->callback(function (array $options): bool {
                    self::assertSame(
                        [
                            'model' => 'claude-sonnet-5-5',
                            'max_tokens' => 4000,
                            'output_config' => ['effort' => 'low'],
                            'messages' => [
                                [
                                    'role' => 'user',
                                    'content' => [
                                        [
                                            'type' => 'image',
                                            'source' => [
                                                'type' => 'base64',
                                                'media_type' => 'image/jpeg',
                                                'data' => base64_encode('raw-image-bytes'),
                                            ],
                                        ],
                                        ['type' => 'text', 'text' => 'Describe this image.'],
                                    ],
                                ],
                            ],
                        ],
                        $options['json'],
                    );
                    self::assertSame('sk-ant-test', $options['headers']['x-api-key']);
                    self::assertSame('2023-06-01', $options['headers']['anthropic-version']);
                    self::assertSame(45, $options['timeout']);

                    return true;
                }),
            )
            ->willReturn($this->jsonResponse([
                'content' => [['type' => 'text', 'text' => '  A cat sitting on a chair.  ']],
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 120, 'output_tokens' => 12],
            ]));

        $result = $this->provider($requestFactory, ['anthropicApiKey' => 'sk-ant-test', 'timeout' => 45])
            ->describeImage('raw-image-bytes', 'image/jpeg', 'Describe this image.');

        $this->assertSame('A cat sitting on a chair.', $result->description);
        $this->assertSame('anthropic', $result->provider);
        $this->assertSame('claude-sonnet-5-5', $result->model);
        $this->assertSame(120, $result->promptTokens);
        $this->assertSame(12, $result->completionTokens);
    }

    #[Test]
    #[DataProvider('modelsByEffortSupport')]
    public function describeImageSendsEffortOnlyToModelsThatAcceptIt(string $model, bool $effortExpected): void
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects($this->once())
            ->method('request')
            ->with(
                $this->anything(),
                'POST',
                $this->callback(function (array $options) use ($model, $effortExpected): bool {
                    self::assertSame($model, $options['json']['model']);
                    self::assertSame($effortExpected, isset($options['json']['output_config']['effort']));
                    self::assertArrayNotHasKey('temperature', $options['json']);
                    self::assertArrayNotHasKey('thinking', $options['json']);
                    self::assertArrayNotHasKey('tool_choice', $options['json']);

                    return true;
                }),
            )
            ->willReturn($this->jsonResponse(['content' => [['type' => 'text', 'text' => 'A description.']]]));

        $this->provider($requestFactory, ['anthropicApiKey' => 'k', 'anthropicModel' => $model])
            ->describeImage('raw-image-bytes', 'image/png', 'p');
    }

    /**
     * @return \Generator<string, array{string, bool}>
     */
    public static function modelsByEffortSupport(): \Generator
    {
        yield 'sonnet 5.5' => ['claude-sonnet-5-5', true];
        yield 'sonnet 5' => ['claude-sonnet-5', true];
        yield 'opus 5.5' => ['claude-opus-5-5', true];
        yield 'opus 4.6' => ['claude-opus-4-6', true];
        yield 'sonnet 4.6' => ['claude-sonnet-4-6', true];
        yield 'haiku 5.5' => ['claude-haiku-5-5', true];
        yield 'fable' => ['claude-fable-5-2', true];
        yield 'sonnet 4.5' => ['claude-sonnet-4-5', false];
        yield 'haiku 4.5' => ['claude-haiku-4-5', false];
        yield 'opus 4.5' => ['claude-opus-4-5', false];
        yield 'sonnet 3.7' => ['claude-3-7-sonnet-latest', false];
    }

    #[Test]
    public function describeImageFallsBackToTheDefaultModelWhenTheNameIsEmpty(): void
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects($this->once())
            ->method('request')
            ->with(
                $this->anything(),
                'POST',
                $this->callback(static fn(array $options): bool => $options['json']['model'] === 'claude-sonnet-5-5'),
            )
            ->willReturn($this->jsonResponse(['content' => [['type' => 'text', 'text' => 'A description.']]]));

        $this->provider($requestFactory, ['anthropicApiKey' => 'k', 'anthropicModel' => ''])
            ->describeImage('raw-image-bytes', 'image/png', 'p');
    }

    #[Test]
    public function describeImageSkipsThinkingBlocksBeforeTheAnswer(): void
    {
        $provider = $this->provider($this->requestFactoryAnswering($this->jsonResponse([
            'content' => [
                ['type' => 'thinking', 'thinking' => 'Reasoning about the image...'],
                ['type' => 'text', 'text' => 'A cat sitting on a chair.'],
            ],
            'stop_reason' => 'end_turn',
        ])));

        $this->assertSame(
            'A cat sitting on a chair.',
            $provider->describeImage('raw-image-bytes', 'image/jpeg', 'p')->description,
        );
    }

    #[Test]
    public function describeImageNamesARefusal(): void
    {
        $provider = $this->provider($this->requestFactoryAnswering($this->jsonResponse([
            'content' => [],
            'stop_reason' => 'refusal',
            'stop_details' => ['type' => 'refusal', 'category' => null],
        ])));

        $this->expectException(VisionRefusedException::class);
        $this->expectExceptionMessage('refused');

        $provider->describeImage('raw-image-bytes', 'image/jpeg', 'p');
    }

    /**
     * A model that thinks long can end in its thinking: no text, stop reason max_tokens. That is a truncated
     * answer, not an empty description.
     */
    #[Test]
    public function describeImageNamesATruncatedAnswer(): void
    {
        $provider = $this->provider($this->requestFactoryAnswering($this->jsonResponse([
            'content' => [['type' => 'thinking', 'thinking' => 'Long reasoning']],
            'stop_reason' => 'max_tokens',
        ])));

        $this->expectException(VisionAnswerTruncatedException::class);
        $this->expectExceptionMessage('token limit');

        $provider->describeImage('raw-image-bytes', 'image/jpeg', 'p');
    }

    #[Test]
    public function describeImageThrowsOnANonSuccessfulHttpStatus(): void
    {
        $response = new Response(statusCode: 401);
        $response->getBody()->write('{"error": {"message": "invalid x-api-key"}}');

        $this->expectException(VisionRequestFailedException::class);

        $this->provider($this->requestFactoryAnswering($response))->describeImage('raw-image-bytes', 'image/jpeg', 'p');
    }

    #[Test]
    #[TestWith([429])]
    #[TestWith([503])]
    public function describeImageTreatsAnOverloadedStatusAsRetryable(int $status): void
    {
        $response = new Response(statusCode: $status, headers: ['Retry-After' => '17']);
        $response->getBody()->write('{"error": {"type": "rate_limit_error"}}');

        try {
            $this->provider($this->requestFactoryAnswering($response))->describeImage('raw-image-bytes', 'image/jpeg', 'p');
            $this->fail('A rate limit has to end in an exception.');
        } catch (RateLimitedException $exception) {
            $this->assertSame(17, $exception->retryAfterSeconds);
        }
    }

    #[Test]
    public function describeImageTreatsA529AsRetryableLikeARateLimit(): void
    {
        $this->expectException(RateLimitedException::class);

        $this->provider($this->requestFactoryAnswering($this->overloadedResponse()))
            ->describeImage('raw-image-bytes', 'image/jpeg', 'p');
    }

    #[Test]
    public function describeImageThrowsWhenTheBodyIsNotJson(): void
    {
        $response = new Response();
        $response->getBody()->write('not json');

        $this->expectException(VisionResponseInvalidException::class);

        $this->provider($this->requestFactoryAnswering($response))->describeImage('raw-image-bytes', 'image/jpeg', 'p');
    }

    #[Test]
    public function describeImageThrowsWhenTheAnswerHasNoText(): void
    {
        $this->expectException(VisionResponseInvalidException::class);
        $this->expectExceptionMessage('did not contain a description');

        $this->provider($this->requestFactoryAnswering($this->jsonResponse(['content' => [], 'stop_reason' => 'end_turn'])))
            ->describeImage('raw-image-bytes', 'image/jpeg', 'p');
    }

    /**
     * @return array<string, mixed>
     */
    private function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['texts' => ['type' => 'array', 'items' => ['type' => 'string']]],
            'required' => ['texts'],
            'additionalProperties' => false,
        ];
    }

    #[Test]
    #[TestWith(['image/png'])]
    #[TestWith(['image/jpeg'])]
    public function generateStructuredSendsTheSchemaAndParsesTheJson(string $mimeType): void
    {
        $schema = $this->schema();
        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects($this->once())
            ->method('request')
            ->with(
                'https://api.anthropic.com/v1/messages',
                'POST',
                $this->callback(function (array $options) use ($schema, $mimeType): bool {
                    self::assertSame('claude-opus-5-5', $options['json']['model']);
                    self::assertSame(16000, $options['json']['max_tokens']);
                    self::assertSame(
                        ['format' => ['type' => 'json_schema', 'schema' => $schema]],
                        $options['json']['output_config'],
                    );
                    self::assertArrayNotHasKey('temperature', $options['json']);
                    self::assertArrayNotHasKey('thinking', $options['json']);

                    $content = $options['json']['messages'][0]['content'];
                    self::assertSame($mimeType, $content[0]['source']['media_type']);
                    self::assertSame(['oversized_image' => 'error'], $content[0]['transformations']);
                    self::assertSame('Find the text.', $content[1]['text']);

                    return true;
                }),
            )
            ->willReturn($this->jsonResponse([
                'content' => [
                    ['type' => 'thinking', 'thinking' => '...'],
                    ['type' => 'text', 'text' => '{"texts": []}'],
                ],
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 900, 'output_tokens' => 7],
            ]));

        $result = $this->provider($requestFactory, ['anthropicApiKey' => 'k', 'anthropicModel' => 'claude-opus-5-5'])
            ->generateStructured('raw-image-bytes', $mimeType, 'Find the text.', $schema, 'text_lines');

        $this->assertSame(['texts' => []], $result->data);
        $this->assertSame('claude-opus-5-5', $result->model);
        $this->assertSame(900, $result->promptTokens);
        $this->assertSame(7, $result->completionTokens);
    }

    #[Test]
    public function generateStructuredNamesARefusalAndATruncation(): void
    {
        $refused = $this->provider($this->requestFactoryAnswering($this->jsonResponse(['content' => [], 'stop_reason' => 'refusal'])));
        try {
            $refused->generateStructured('raw-image-bytes', 'image/png', 'p', $this->schema(), 'text_lines');
            $this->fail('A refusal has to end in an exception.');
        } catch (VisionRefusedException) {
        }

        $this->expectException(VisionAnswerTruncatedException::class);
        $this->provider($this->requestFactoryAnswering($this->jsonResponse([
            'content' => [['type' => 'text', 'text' => '{"texts": [']],
            'stop_reason' => 'max_tokens',
        ])))->generateStructured('raw-image-bytes', 'image/png', 'p', $this->schema(), 'text_lines');
    }

    #[Test]
    #[TestWith(['not json'])]
    #[TestWith(['"a string"'])]
    public function generateStructuredThrowsOnInvalidJson(string $text): void
    {
        $provider = $this->provider($this->requestFactoryAnswering($this->jsonResponse([
            'content' => [['type' => 'text', 'text' => $text]],
            'stop_reason' => 'end_turn',
        ])));

        $this->expectException(VisionResponseInvalidException::class);

        $provider->generateStructured('raw-image-bytes', 'image/png', 'p', $this->schema(), 'text_lines');
    }

    #[Test]
    public function generateStructuredRetriesAsRateLimited(): void
    {
        $provider = $this->provider($this->requestFactoryAnswering($this->overloadedResponse()));

        $this->expectException(RateLimitedException::class);

        $provider->generateStructured('raw-image-bytes', 'image/png', 'p', $this->schema(), 'text_lines');
    }
}
