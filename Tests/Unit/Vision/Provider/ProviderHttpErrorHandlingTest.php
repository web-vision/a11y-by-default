<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\Vision\Provider;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Configuration\PhpExtensionAvailability;
use FGTCLB\A11yByDefault\Exception\RateLimitedException;
use FGTCLB\A11yByDefault\Vision\Provider\AnthropicProvider;
use FGTCLB\A11yByDefault\Vision\Provider\OllamaProvider;
use FGTCLB\A11yByDefault\Vision\Provider\OpenAiProvider;
use FGTCLB\A11yByDefault\Vision\VisionProviderInterface;
use FGTCLB\A11yByDefault\Vision\VisionResponseDecoder;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\Client\GuzzleClientFactory;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * The other provider tests hand a ready-made 429 response to a mocked RequestFactory, which cannot happen in
 * production: the Guzzle client of the core throws on every 4xx/5xx unless the request says otherwise. This test
 * runs the real client against a mock handler.
 */
final class ProviderHttpErrorHandlingTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    /**
     * @return \Generator<string, array{class-string<VisionProviderInterface>, int}>
     */
    public static function providersAndStatusCodes(): \Generator
    {
        foreach ([AnthropicProvider::class, OpenAiProvider::class, OllamaProvider::class] as $class) {
            foreach ([429, 529] as $status) {
                yield $class . ' ' . $status => [$class, $status];
            }
        }
    }

    /**
     * @param class-string<VisionProviderInterface> $class
     */
    #[Test]
    #[DataProvider('providersAndStatusCodes')]
    public function aThrottledRequestEndsAsRateLimitedAndNotAsGuzzleException(string $class, int $status): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['HTTP']['handler'] = HandlerStack::create(
            new MockHandler([new Response($status, ['Retry-After' => '5'], '{"error": "throttled"}')]),
        );
        $extensionConfiguration = $this->createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willReturn([
            'anthropicApiKey' => 'sk-ant-test',
            'openaiApiKey' => 'sk-test',
            'ollamaEndpoint' => 'http://localhost:11434',
        ]);
        $provider = new $class(
            new RequestFactory(new GuzzleClientFactory()),
            new FeatureToggles($extensionConfiguration, $this->createStub(PhpExtensionAvailability::class)),
            new VisionResponseDecoder(),
        );

        try {
            $provider->describeImage('raw-image-bytes', 'image/jpeg', 'p');
            $this->fail('A throttled request has to end in an exception.');
        } catch (RateLimitedException $exception) {
            $this->assertSame(5, $exception->retryAfterSeconds);
        }
    }
}
