<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\Vision\Provider;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Configuration\PhpExtensionAvailability;
use FGTCLB\A11yByDefault\Exception\RateLimitedException;
use FGTCLB\A11yByDefault\Exception\VisionAnswerTruncatedException;
use FGTCLB\A11yByDefault\Exception\VisionRequestFailedException;
use FGTCLB\A11yByDefault\Exception\VisionResponseInvalidException;
use FGTCLB\A11yByDefault\Vision\Provider\OllamaProvider;
use FGTCLB\A11yByDefault\Vision\VisionResponseDecoder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class OllamaProviderTest extends UnitTestCase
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

    private function make(RequestFactory $requestFactory, FeatureToggles $featureToggles): OllamaProvider
    {
        return new OllamaProvider($requestFactory, $featureToggles, new VisionResponseDecoder());
    }

    #[Test]
    public function isAvailableIsFalseWithoutAnEndpoint(): void
    {
        $provider = $this->make($this->createStub(RequestFactory::class), $this->extConfig([]));

        $this->assertFalse($provider->isAvailable());
    }

    #[Test]
    public function isAvailableIsTrueWithAnEndpoint(): void
    {
        $provider = $this->make(
            $this->createStub(RequestFactory::class),
            $this->extConfig(['ollamaEndpoint' => 'http://localhost:11434'])
        );

        $this->assertTrue($provider->isAvailable());
    }

    #[Test]
    public function providerNameIsOllama(): void
    {
        $provider = $this->make($this->createStub(RequestFactory::class), $this->extConfig([]));

        $this->assertSame('ollama', $provider->getProviderName());
    }

    #[Test]
    public function describeImageSendsTheExpectedRequestAndParsesTheResponse(): void
    {
        $response = new Response();
        $response->getBody()->write(json_encode([
            'message' => ['content' => '  A dog running on a beach.  '],
        ], JSON_THROW_ON_ERROR));

        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects($this->once())
            ->method('request')
            ->with(
                'http://localhost:11434/api/chat',
                'POST',
                $this->callback(function (array $options): bool {
                    self::assertSame('qwen2.5vl:7b', $options['json']['model']);
                    self::assertFalse($options['json']['stream']);
                    self::assertSame('Describe this image.', $options['json']['messages'][0]['content']);
                    self::assertSame(
                        [base64_encode('raw-image-bytes')],
                        $options['json']['messages'][0]['images']
                    );

                    return true;
                })
            )
            ->willReturn($response);

        $provider = $this->make($requestFactory, $this->extConfig([
            // Trailing slash must be stripped so the URL is not built with a double slash.
            'ollamaEndpoint' => 'http://localhost:11434/',
            'ollamaModel' => 'qwen2.5vl:7b',
        ]));

        $result = $provider->describeImage('raw-image-bytes', 'image/jpeg', 'Describe this image.');

        $this->assertSame('A dog running on a beach.', $result->description);
        $this->assertSame('ollama', $result->provider);
        $this->assertSame('qwen2.5vl:7b', $result->model);
    }

    #[Test]
    public function throwsOnANonSuccessfulHttpStatus(): void
    {
        $response = new Response(statusCode: 500);
        $response->getBody()->write(json_encode(['error' => 'model not found'], JSON_THROW_ON_ERROR));

        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->method('request')->willReturn($response);

        $provider = $this->make($requestFactory, $this->extConfig(['ollamaEndpoint' => 'http://localhost:11434']));

        $this->expectException(VisionRequestFailedException::class);

        $provider->describeImage('raw-image-bytes', 'image/jpeg', 'Describe this image.');
    }

    #[Test]
    public function throwsWhenTheResponseBodyIsNotValidJson(): void
    {
        $response = new Response();
        $response->getBody()->write('not json');

        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->method('request')->willReturn($response);

        $provider = $this->make($requestFactory, $this->extConfig(['ollamaEndpoint' => 'http://localhost:11434']));

        $this->expectException(VisionResponseInvalidException::class);

        $provider->describeImage('raw-image-bytes', 'image/jpeg', 'Describe this image.');
    }

    #[Test]
    public function throwsWhenTheResponseContainsNoDescription(): void
    {
        $response = new Response();
        $response->getBody()->write(json_encode(['message' => []], JSON_THROW_ON_ERROR));

        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->method('request')->willReturn($response);

        $provider = $this->make($requestFactory, $this->extConfig(['ollamaEndpoint' => 'http://localhost:11434']));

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
            ->willThrowException(new ExtensionConfigurationExtensionNotConfiguredException('not configured', 1797253437));

        $provider = $this->make(
            $this->createStub(RequestFactory::class),
            new FeatureToggles($extensionConfiguration, $this->createStub(PhpExtensionAvailability::class))
        );

        $this->assertFalse($provider->isAvailable());
        $this->assertSame('ollama', $provider->getProviderName());
    }

    #[Test]
    public function boundsTheOutputAndUsesALowTemperature(): void
    {
        $response = new Response();
        $response->getBody()->write(json_encode([
            'message' => ['content' => 'A description.'],
        ], JSON_THROW_ON_ERROR));

        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects($this->once())
            ->method('request')
            ->with(
                $this->anything(),
                'POST',
                $this->callback(function (array $options): bool {
                    self::assertSame(0.3, $options['json']['options']['temperature']);
                    self::assertSame(300, $options['json']['options']['num_predict']);

                    return true;
                })
            )
            ->willReturn($response);

        $provider = $this->make(
            $requestFactory,
            $this->extConfig(['ollamaEndpoint' => 'http://ollama:11434'])
        );

        $provider->describeImage('raw-image-bytes', 'image/jpeg', 'Describe this image.');
    }

    #[Test]
    public function describeImageThrowsOnATruncatedAnswerAndDisablesHttpErrors(): void
    {
        $response = new Response();
        $response->getBody()->write(json_encode([
            'message' => ['content' => 'A dog running on a'],
            'done_reason' => 'length',
        ], JSON_THROW_ON_ERROR));

        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects($this->once())
            ->method('request')
            ->with(
                $this->anything(),
                'POST',
                $this->callback(static fn(array $options): bool => $options['http_errors'] === false)
            )
            ->willReturn($response);

        $this->expectException(VisionAnswerTruncatedException::class);

        $this->make($requestFactory, $this->extConfig(['ollamaEndpoint' => 'http://localhost:11434']))
            ->describeImage('raw-image-bytes', 'image/jpeg', 'p');
    }

    /**
     * @return array<string, mixed>
     */
    private function contrastSchema(): array
    {
        return ['type' => 'object', 'properties' => ['texts' => ['type' => 'array', 'items' => ['type' => 'string']]], 'required' => ['texts'], 'additionalProperties' => false];
    }

    private function structuredProvider(Response $response): OllamaProvider
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->method('request')->willReturn($response);

        return $this->make($requestFactory, $this->extConfig(['ollamaEndpoint' => 'http://localhost:11434']));
    }

    private function structuredResponse(string $content, string $doneReason = 'stop'): Response
    {
        $response = new Response();
        $response->getBody()->write(json_encode([
            'message' => ['role' => 'assistant', 'content' => $content],
            'done_reason' => $doneReason,
            'prompt_eval_count' => 700,
            'eval_count' => 11,
        ], JSON_THROW_ON_ERROR));

        return $response;
    }

    #[Test]
    #[TestWith(['image/png'])]
    #[TestWith(['image/jpeg'])]
    public function generateStructuredSendsSchemaAndParsesJson(string $mimeType): void
    {
        $schema = $this->contrastSchema();

        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects($this->once())
            ->method('request')
            ->with(
                'http://localhost:11434/api/chat',
                'POST',
                $this->callback(function (array $options) use ($schema): bool {
                    self::assertSame(['Content-Type' => 'application/json'], $options['headers']);
                    self::assertSame(45, $options['timeout']);
                    self::assertSame('qwen2.5vl:7b', $options['json']['model']);
                    self::assertFalse($options['json']['stream']);
                    self::assertSame($schema, $options['json']['format']);
                    self::assertSame(['temperature' => 0, 'num_predict' => 16000], $options['json']['options']);
                    self::assertSame('Find the text.', $options['json']['messages'][0]['content']);
                    self::assertSame([base64_encode('raw-image-bytes')], $options['json']['messages'][0]['images']);

                    return true;
                })
            )
            ->willReturn($this->structuredResponse('{"texts": []}'));

        $provider = $this->make($requestFactory, $this->extConfig([
            'ollamaEndpoint' => 'http://localhost:11434',
            'timeout' => 45,
        ]));

        $result = $provider->generateStructured('raw-image-bytes', $mimeType, 'Find the text.', $schema, 'text_lines');

        $this->assertSame(['texts' => []], $result->data);
        $this->assertSame('ollama', $result->provider);
        $this->assertSame('qwen2.5vl:7b', $result->model);
        $this->assertSame(700, $result->promptTokens);
        $this->assertSame(11, $result->completionTokens);
    }

    #[Test]
    public function generateStructuredThrowsOnTruncation(): void
    {
        $provider = $this->structuredProvider($this->structuredResponse('{"texts": [', 'length'));

        $this->expectException(VisionAnswerTruncatedException::class);

        $provider->generateStructured('raw-image-bytes', 'image/png', 'p', $this->contrastSchema(), 'text_lines');
    }

    #[Test]
    #[TestWith(['not json'])]
    #[TestWith(['"a string"'])]
    public function generateStructuredThrowsOnInvalidJson(string $text): void
    {
        $provider = $this->structuredProvider($this->structuredResponse($text));

        $this->expectException(VisionResponseInvalidException::class);

        $provider->generateStructured('raw-image-bytes', 'image/png', 'p', $this->contrastSchema(), 'text_lines');
    }

    #[Test]
    public function generateStructuredRetriesAsRateLimited(): void
    {
        $body = $this->createStub(StreamInterface::class);
        $body->method('__toString')->willReturn('{"error": "overloaded"}');
        $response = $this->createStub(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(529);
        $response->method('getBody')->willReturn($body);
        $response->method('getHeaderLine')->willReturn('');

        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->method('request')->willReturn($response);
        $provider = $this->make($requestFactory, $this->extConfig(['ollamaEndpoint' => 'http://localhost:11434']));

        $this->expectException(RateLimitedException::class);

        $provider->generateStructured('raw-image-bytes', 'image/png', 'p', $this->contrastSchema(), 'text_lines');
    }
}
