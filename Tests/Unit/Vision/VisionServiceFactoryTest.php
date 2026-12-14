<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\Vision;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Configuration\PhpExtensionAvailability;
use FGTCLB\A11yByDefault\Exception\StructuredOutputNotSupportedException;
use FGTCLB\A11yByDefault\Exception\UnknownVisionProviderException;
use FGTCLB\A11yByDefault\Exception\VisionProviderUnavailableException;
use FGTCLB\A11yByDefault\Vision\StructuredOutputProviderInterface;
use FGTCLB\A11yByDefault\Vision\VisionProviderInterface;
use FGTCLB\A11yByDefault\Vision\VisionServiceFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class VisionServiceFactoryTest extends UnitTestCase
{
    private function provider(string $name, bool $available): VisionProviderInterface
    {
        $provider = $this->createMock(VisionProviderInterface::class);
        $provider->method('getProviderName')->willReturn($name);
        $provider->method('isAvailable')->willReturn($available);

        return $provider;
    }

    private function toggles(string $provider): FeatureToggles
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->with('a11y_by_default')->willReturn(['provider' => $provider]);

        return new FeatureToggles($extensionConfiguration, $this->createStub(PhpExtensionAvailability::class));
    }

    #[Test]
    public function returnsTheConfiguredProvider(): void
    {
        $anthropic = $this->provider('anthropic', true);

        $factory = new VisionServiceFactory([$this->provider('ollama', true), $anthropic], $this->toggles('anthropic'));

        $this->assertSame($anthropic, $factory->getDefault());
    }

    /**
     * Falling back would silently send images to another service than the one the integrator configured, for
     * example to a cloud API although "ollama" was chosen for data protection reasons.
     */
    #[Test]
    public function throwsInsteadOfFallingBackWhenTheConfiguredProviderIsUnavailable(): void
    {
        $factory = new VisionServiceFactory(
            [$this->provider('ollama', true), $this->provider('anthropic', false)],
            $this->toggles('anthropic'),
        );

        $this->expectException(VisionProviderUnavailableException::class);
        $this->expectExceptionMessageMatches('/anthropic/');

        $factory->getDefault();
    }

    #[Test]
    public function throwsWhenNoProviderOfTheConfiguredNameIsRegistered(): void
    {
        $factory = new VisionServiceFactory([$this->provider('openai', true)], $this->toggles('ollama'));

        $this->expectException(UnknownVisionProviderException::class);

        $factory->getDefault();
    }

    #[Test]
    public function anInstallationThatNeverSavedItsConfigurationGetsTheDefaultProviderOrAnUnavailableError(): void
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')
            ->willThrowException(new ExtensionConfigurationExtensionNotConfiguredException('missing', 1797253433));
        $toggles = new FeatureToggles($extensionConfiguration, $this->createStub(PhpExtensionAvailability::class));

        $factory = new VisionServiceFactory([$this->provider('ollama', false)], $toggles);

        $this->expectException(VisionProviderUnavailableException::class);

        $factory->getDefault();
    }

    #[Test]
    public function getStructuredReturnsAProviderThatSupportsIt(): void
    {
        /** @var VisionProviderInterface&StructuredOutputProviderInterface&MockObject $structured */
        $structured = $this->createMockForIntersectionOfInterfaces([
            VisionProviderInterface::class,
            StructuredOutputProviderInterface::class,
        ]);
        $structured->method('getProviderName')->willReturn('anthropic');
        $structured->method('isAvailable')->willReturn(true);

        $factory = new VisionServiceFactory([$structured], $this->toggles('anthropic'));

        $this->assertSame($structured, $factory->getStructured());
    }

    #[Test]
    public function getStructuredRejectsAProviderWithoutStructuredOutput(): void
    {
        $factory = new VisionServiceFactory([$this->provider('ollama', true)], $this->toggles('ollama'));

        $this->expectException(StructuredOutputNotSupportedException::class);

        $factory->getStructured();
    }
}
