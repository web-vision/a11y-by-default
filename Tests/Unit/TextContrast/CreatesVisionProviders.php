<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\TextContrast;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Configuration\PhpExtensionAvailability;
use FGTCLB\A11yByDefault\Vision\StructuredOutputProviderInterface;
use FGTCLB\A11yByDefault\Vision\VisionProviderInterface;
use FGTCLB\A11yByDefault\Vision\VisionServiceFactory;
use PHPUnit\Framework\MockObject\MockObject;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

/**
 * The {@see VisionServiceFactory} is final, so a test hands it a provider double instead of doubling the factory.
 * The provider is replaced where the HTTP client would be: the factory, the provider selection and the structured
 * answer interface are the real ones.
 */
trait CreatesVisionProviders
{
    /**
     * @return StructuredOutputProviderInterface&VisionProviderInterface&MockObject
     */
    protected function createStructuredProvider(): StructuredOutputProviderInterface&VisionProviderInterface&MockObject
    {
        /** @var StructuredOutputProviderInterface&VisionProviderInterface&MockObject $provider */
        $provider = $this->createMockForIntersectionOfInterfaces([
            StructuredOutputProviderInterface::class,
            VisionProviderInterface::class,
        ]);
        $provider->method('getProviderName')->willReturn('ollama');
        $provider->method('isAvailable')->willReturn(true);

        return $provider;
    }

    protected function createVisionFactory(VisionProviderInterface $provider): VisionServiceFactory
    {
        $configuration = $this->createStub(ExtensionConfiguration::class);
        $configuration->method('get')->willReturn([]);
        $availability = new class () implements PhpExtensionAvailability {
            public function isLoaded(string $extension): bool
            {
                return true;
            }
        };

        return new VisionServiceFactory([$provider], new FeatureToggles($configuration, $availability));
    }
}
