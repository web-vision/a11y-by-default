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
use FGTCLB\A11yByDefault\Vision\Provider\OpenAiProvider;
use FGTCLB\A11yByDefault\Vision\VisionResponseDecoder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class OpenAiProviderTest extends UnitTestCase
{
    /**
     * FeatureToggles is final, so the real service is built around a mocked ExtensionConfiguration.
     *
     * @param array<string, mixed> $config
     */
    private function extConfig(array $config): FeatureToggles
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->with('a11y_by_default')->willReturn($config);

        return new FeatureToggles($extensionConfiguration, $this->createStub(PhpExtensionAvailability::class));
    }

    private function make(RequestFactory $requestFactory, FeatureToggles $featureToggles): OpenAiProvider
    {
        return new OpenAiProvider($requestFactory, $featureToggles, new VisionResponseDecoder());
    }

    #[Test]
    public function isAvailableIsFalseWithoutAnApiKey(): void
    {
        $provider = $this->make($this->createStub(RequestFactory::class), $this->extConfig([]));

        $this->assertFalse($provider->isAvailable());
    }

    #[Test]
    public function isAvailableIsTrueWithAnApiKey(): void
    {
        $provider = $this->make(
            $this->createStub(RequestFactory::class),
            $this->extConfig(['openaiApiKey' => 'sk-test'])
        );

        $this->assertTrue($provider->isAvailable());
    }

    #[Test]
    public function providerNameIsOpenai(): void
    {
        $provider = $this->make($this->createStub(RequestFactory::class), $this->extConfig([]));

        $this->assertSame('openai', $provider->getProviderName());
    }

    #[Test]
    public function describeImageSendsTheExpectedRequestAndParsesTheResponse(): void
    {
        $response = new Response();
        $response->getBody()->write(json_encode([
            'choices' => [['message' => ['content' => '  A sunset over the mountains.  ']]],
            'usage' => ['prompt_tokens' => 200, 'completion_tokens' => 15],
        ], JSON_THROW_ON_ERROR));

        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects($this->once())
            ->method('request')
            ->with(
                'https://api.openai.com/v1/chat/completions',
                'POST',
                $this->callback(function (array $options): bool {
                    self::assertSame('Bearer sk-test', $options['headers']['Authorization']);
                    self::assertSame('gpt-4o', $options['json']['model']);

                    $content = $options['json']['messages'][0]['content'];
                    self::assertSame('Describe this image.', $content[0]['text']);
                    self::assertSame(
                        'data:image/jpeg;base64,' . base64_encode('raw-image-bytes'),
                        $content[1]['image_url']['url']
                    );

                    return true;
                })
            )
            ->willReturn($response);

        $provider = $this->make($requestFactory, $this->extConfig([
            'openaiApiKey' => 'sk-test',
            'openaiModel' => 'gpt-4o',
        ]));

        $result = $provider->describeImage('raw-image-bytes', 'image/jpeg', 'Describe this image.');

        $this->assertSame('A sunset over the mountains.', $result->description);
        $this->assertSame('openai', $result->provider);
        $this->assertSame('gpt-4o', $result->model);
        $this->assertSame(200, $result->promptTokens);
        $this->assertSame(15, $result->completionTokens);
    }

    #[Test]
    public function throwsOnANonSuccessfulHttpStatus(): void
    {
        $response = new Response(statusCode: 500);
        $response->getBody()->write(json_encode(['error' => ['message' => 'rate limited']], JSON_THROW_ON_ERROR));

        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->method('request')->willReturn($response);

        $provider = $this->make($requestFactory, $this->extConfig(['openaiApiKey' => 'sk-test']));

        $this->expectException(VisionRequestFailedException::class);

        $provider->describeImage('raw-image-bytes', 'image/jpeg', 'Describe this image.');
    }

    /**
     * OpenAI occasionally answers with a 503 rather than a 429; it is worth
     * retrying just the same, so it must map to RateLimitedException, not a
     * generic RuntimeException that counts the image as failed outright.
     */
    #[Test]
    public function treatsA503AsRetryableLikeARateLimit(): void
    {
        $response = new Response(statusCode: 503);
        $response->getBody()->write('service unavailable');

        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->method('request')->willReturn($response);

        $provider = $this->make($requestFactory, $this->extConfig(['openaiApiKey' => 'sk-test']));

        $this->expectException(RateLimitedException::class);

        $provider->describeImage('raw-image-bytes', 'image/jpeg', 'Describe this image.');
    }

    #[Test]
    public function throwsWhenTheResponseBodyIsNotValidJson(): void
    {
        $response = new Response();
        $response->getBody()->write('not json');

        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->method('request')->willReturn($response);

        $provider = $this->make($requestFactory, $this->extConfig(['openaiApiKey' => 'sk-test']));

        $this->expectException(VisionResponseInvalidException::class);

        $provider->describeImage('raw-image-bytes', 'image/jpeg', 'Describe this image.');
    }

    #[Test]
    public function throwsWhenTheResponseContainsNoDescription(): void
    {
        $response = new Response();
        $response->getBody()->write(json_encode(['choices' => []], JSON_THROW_ON_ERROR));

        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->method('request')->willReturn($response);

        $provider = $this->make($requestFactory, $this->extConfig(['openaiApiKey' => 'sk-test']));

        $this->expectException(VisionResponseInvalidException::class);

        $provider->describeImage('raw-image-bytes', 'image/jpeg', 'Describe this image.');
    }

    /**
     * On an installation where the extension configuration has never been
     * saved, ExtensionConfiguration::get() throws. The providers are resolved
     * through a tagged iterator, so an exception here would break every
     * backend form rendering the alt text wizard -- not just an actual
     * generation attempt.
     */
    #[Test]
    public function constructsWithoutASavedExtensionConfiguration(): void
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')
            ->willThrowException(new ExtensionConfigurationExtensionNotConfiguredException('not configured', 1797253436));

        $provider = $this->make(
            $this->createStub(RequestFactory::class),
            new FeatureToggles($extensionConfiguration, $this->createStub(PhpExtensionAvailability::class))
        );

        $this->assertFalse($provider->isAvailable());
        $this->assertSame('openai', $provider->getProviderName());
    }

    /**
     * max_tokens is deprecated in OpenAI's API specification and rejected by
     * the o-series models, so the ceiling must go into max_completion_tokens.
     */
    #[Test]
    public function boundsTheOutputAndUsesALowTemperature(): void
    {
        $response = new Response();
        $response->getBody()->write(json_encode([
            'choices' => [['message' => ['content' => 'A description.']]],
        ], JSON_THROW_ON_ERROR));

        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects($this->once())
            ->method('request')
            ->with(
                $this->anything(),
                'POST',
                $this->callback(function (array $options): bool {
                    self::assertSame(300, $options['json']['max_completion_tokens']);
                    self::assertArrayNotHasKey('max_tokens', $options['json']);
                    self::assertSame(0.3, $options['json']['temperature']);

                    return true;
                })
            )
            ->willReturn($response);

        $provider = $this->make($requestFactory, $this->extConfig(['openaiApiKey' => 'sk-test']));

        $provider->describeImage('raw-image-bytes', 'image/jpeg', 'Describe this image.');
    }

    /**
     * Reasoning models (o1/o3/o4-*, gpt-5*) answer a request carrying any
     * temperature but their default (1) with HTTP 400 "Unsupported
     * parameter: 'temperature'". The model name comes from the extension
     * configuration, so sending it unconditionally would break the provider
     * on a perfectly reasonable model choice.
     */
    #[Test]
    #[TestWith(['o3-mini'])]
    #[TestWith(['o1'])]
    #[TestWith(['gpt-5'])]
    #[TestWith(['gpt-5-mini'])]
    public function sendsNoTemperatureForAReasoningModel(string $model): void
    {
        $response = new Response();
        $response->getBody()->write(json_encode([
            'choices' => [['message' => ['content' => 'A description.']]],
        ], JSON_THROW_ON_ERROR));

        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects($this->once())
            ->method('request')
            ->with(
                $this->anything(),
                'POST',
                $this->callback(function (array $options): bool {
                    self::assertArrayNotHasKey('temperature', $options['json']);
                    // The hidden reasoning counts against the budget, so it is larger and the effort low.
                    self::assertSame('low', $options['json']['reasoning_effort']);
                    self::assertSame(4000, $options['json']['max_completion_tokens']);
                    self::assertFalse($options['http_errors']);

                    return true;
                })
            )
            ->willReturn($response);

        $provider = $this->make($requestFactory, $this->extConfig([
            'openaiApiKey' => 'sk-test',
            'openaiModel' => $model,
        ]));

        $provider->describeImage('raw-image-bytes', 'image/jpeg', 'Describe this image.');
    }

    #[Test]
    public function describeImageThrowsOnARefusal(): void
    {
        $response = new Response();
        $response->getBody()->write(json_encode([
            'choices' => [['message' => ['content' => null, 'refusal' => 'I cannot help with that.'], 'finish_reason' => 'stop']],
        ], JSON_THROW_ON_ERROR));
        $requestFactory = $this->createStub(RequestFactory::class);
        $requestFactory->method('request')->willReturn($response);

        $this->expectException(VisionRefusedException::class);

        $this->make($requestFactory, $this->extConfig(['openaiApiKey' => 'sk-test']))
            ->describeImage('raw-image-bytes', 'image/jpeg', 'p');
    }

    /**
     * A cut-off but non-empty answer must not be saved as an alt text.
     */
    #[Test]
    public function describeImageThrowsOnATruncatedAnswer(): void
    {
        $response = new Response();
        $response->getBody()->write(json_encode([
            'choices' => [['message' => ['content' => 'A dog running on a'], 'finish_reason' => 'length']],
        ], JSON_THROW_ON_ERROR));
        $requestFactory = $this->createStub(RequestFactory::class);
        $requestFactory->method('request')->willReturn($response);

        $this->expectException(VisionAnswerTruncatedException::class);

        $this->make($requestFactory, $this->extConfig(['openaiApiKey' => 'sk-test']))
            ->describeImage('raw-image-bytes', 'image/jpeg', 'p');
    }

    /**
     * @return array<string, mixed>
     */
    private function contrastSchema(): array
    {
        return ['type' => 'object', 'properties' => ['texts' => ['type' => 'array', 'items' => ['type' => 'string']]], 'required' => ['texts'], 'additionalProperties' => false];
    }

    private function structuredProvider(Response $response, string $model = 'gpt-4o'): OpenAiProvider
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->method('request')->willReturn($response);

        return $this->make($requestFactory, $this->extConfig(['openaiApiKey' => 'sk-test', 'openaiModel' => $model]));
    }

    /**
     * @param array<string, mixed> $choice
     */
    private function structuredResponse(array $choice): Response
    {
        $response = new Response();
        $response->getBody()->write(json_encode([
            'choices' => [$choice],
            'usage' => ['prompt_tokens' => 800, 'completion_tokens' => 9],
        ], JSON_THROW_ON_ERROR));

        return $response;
    }

    #[Test]
    #[TestWith(['image/png', 'gpt-4o', true])]
    #[TestWith(['image/jpeg', 'gpt-5', false])]
    public function generateStructuredSendsSchemaAndParsesJson(string $mimeType, string $model, bool $expectTemperature): void
    {
        $schema = $this->contrastSchema();
        $response = $this->structuredResponse([
            'message' => ['content' => '{"texts": []}', 'refusal' => null],
            'finish_reason' => 'stop',
        ]);

        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects($this->once())
            ->method('request')
            ->with(
                'https://api.openai.com/v1/chat/completions',
                'POST',
                $this->callback(function (array $options) use ($schema, $mimeType, $model, $expectTemperature): bool {
                    self::assertSame('Bearer sk-test', $options['headers']['Authorization']);
                    self::assertSame(45, $options['timeout']);
                    self::assertSame($model, $options['json']['model']);
                    self::assertSame(16000, $options['json']['max_completion_tokens']);
                    self::assertSame(
                        ['type' => 'json_schema', 'json_schema' => ['name' => 'text_lines', 'strict' => true, 'schema' => $schema]],
                        $options['json']['response_format']
                    );
                    self::assertSame($expectTemperature, array_key_exists('temperature', $options['json']));

                    $content = $options['json']['messages'][0]['content'];
                    self::assertSame('Find the text.', $content[0]['text']);
                    self::assertSame('data:' . $mimeType . ';base64,' . base64_encode('raw-image-bytes'), $content[1]['image_url']['url']);

                    return true;
                })
            )
            ->willReturn($response);

        $provider = $this->make($requestFactory, $this->extConfig([
            'openaiApiKey' => 'sk-test',
            'openaiModel' => $model,
            'timeout' => 45,
        ]));

        $result = $provider->generateStructured('raw-image-bytes', $mimeType, 'Find the text.', $schema, 'text_lines');

        $this->assertSame(['texts' => []], $result->data);
        $this->assertSame('openai', $result->provider);
        $this->assertSame($model, $result->model);
        $this->assertSame(800, $result->promptTokens);
        $this->assertSame(9, $result->completionTokens);
    }

    #[Test]
    public function generateStructuredThrowsOnRefusal(): void
    {
        $provider = $this->structuredProvider($this->structuredResponse([
            'message' => ['content' => null, 'refusal' => 'no'],
            'finish_reason' => 'stop',
        ]));

        $this->expectException(VisionRefusedException::class);

        $provider->generateStructured('raw-image-bytes', 'image/png', 'p', $this->contrastSchema(), 'text_lines');
    }

    #[Test]
    public function generateStructuredThrowsOnTruncation(): void
    {
        $provider = $this->structuredProvider($this->structuredResponse([
            'message' => ['content' => '{"texts": [', 'refusal' => null],
            'finish_reason' => 'length',
        ]));

        $this->expectException(VisionAnswerTruncatedException::class);

        $provider->generateStructured('raw-image-bytes', 'image/png', 'p', $this->contrastSchema(), 'text_lines');
    }

    #[Test]
    #[TestWith(['not json'])]
    #[TestWith(['"a string"'])]
    public function generateStructuredThrowsOnInvalidJson(string $text): void
    {
        $provider = $this->structuredProvider($this->structuredResponse([
            'message' => ['content' => $text, 'refusal' => null],
            'finish_reason' => 'stop',
        ]));

        $this->expectException(VisionResponseInvalidException::class);

        $provider->generateStructured('raw-image-bytes', 'image/png', 'p', $this->contrastSchema(), 'text_lines');
    }

    #[Test]
    public function generateStructuredRetriesAsRateLimited(): void
    {
        $response = new Response(statusCode: 429);
        $response->getBody()->write('{"error": {"message": "rate limited"}}');

        $provider = $this->structuredProvider($response);

        $this->expectException(RateLimitedException::class);

        $provider->generateStructured('raw-image-bytes', 'image/png', 'p', $this->contrastSchema(), 'text_lines');
    }
}
