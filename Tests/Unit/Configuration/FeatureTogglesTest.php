<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\Configuration;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Configuration\PhpExtensionAvailability;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FeatureTogglesTest extends UnitTestCase
{
    #[Test]
    #[DataProvider('textContrastProvider')]
    public function textContrastNeedsTheSwitchAndGd(string $switch, bool $gdLoaded, bool $expected): void
    {
        $subject = new FeatureToggles(
            $this->configuration(['features' => ['textContrast' => $switch]]),
            $this->availability($gdLoaded),
        );

        $this->assertSame($expected, $subject->textContrastEnabled());
        $this->assertSame($switch === '1', $subject->textContrastConfigured());
    }

    public static function textContrastProvider(): \Generator
    {
        yield 'switch on, gd present' => ['switch' => '1', 'gdLoaded' => true, 'expected' => true];
        yield 'switch on, gd missing' => ['switch' => '1', 'gdLoaded' => false, 'expected' => false];
        yield 'switch off, gd present' => ['switch' => '0', 'gdLoaded' => true, 'expected' => false];
        yield 'switch off, gd missing' => ['switch' => '0', 'gdLoaded' => false, 'expected' => false];
    }

    #[Test]
    public function aiAltTextAndFileNameCheckFollowTheirSwitchWithoutGd(): void
    {
        $subject = new FeatureToggles(
            $this->configuration(['features' => ['aiAltText' => '1', 'fileNameCheck' => '1']]),
            $this->availability(false),
        );

        $this->assertTrue($subject->aiAltTextEnabled());
        $this->assertTrue($subject->fileNameCheckEnabled());
    }

    #[Test]
    public function everythingIsOffAndDefaultedWhenTheConfigurationWasNeverSaved(): void
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willThrowException(
            new ExtensionConfigurationExtensionNotConfiguredException('missing', 1797253200),
        );
        $subject = new FeatureToggles($extensionConfiguration, $this->availability(true));

        $this->assertFalse($subject->aiAltTextEnabled());
        $this->assertFalse($subject->textContrastEnabled());
        $this->assertFalse($subject->fileNameCheckEnabled());
        $this->assertTrue($subject->disableBuiltInImageRules());
        $this->assertSame(5, $subject->suspiciousAltTextMinLength());
        $this->assertSame('ollama', $subject->vision()->provider);
        $this->assertSame('claude-sonnet-5-5', $subject->vision()->anthropicModel);
        $this->assertSame(300, $subject->vision()->timeout);
    }

    #[Test]
    #[DataProvider('brokenConfigurationProvider')]
    public function brokenConfigurationFallsBackToDefaults(mixed $configuration): void
    {
        $subject = new FeatureToggles($this->configuration($configuration), $this->availability(true));

        $this->assertFalse($subject->aiAltTextEnabled());
        $this->assertFalse($subject->textContrastEnabled());
        $this->assertTrue($subject->disableBuiltInImageRules());
        $this->assertSame(5, $subject->suspiciousAltTextMinLength());
        $this->assertSame('ollama', $subject->vision()->provider);
        $this->assertSame(300, $subject->vision()->timeout);
    }

    public static function brokenConfigurationProvider(): \Generator
    {
        yield 'not an array' => ['configuration' => 'broken'];
        yield 'null' => ['configuration' => null];
        yield 'features is a string' => ['configuration' => ['features' => 'on']];
        yield 'values are arrays' => [
            'configuration' => [
                'features' => ['aiAltText' => ['x'], 'textContrast' => ['x']],
                'provider' => ['x'],
                'timeout' => ['x'],
                'suspiciousAltTextMinLength' => ['x'],
                'disableBuiltInImageRules' => ['x'],
            ],
        ];
        yield 'unknown provider and empty values' => [
            'configuration' => ['provider' => 'unknown', 'timeout' => '', 'suspiciousAltTextMinLength' => ''],
        ];
    }

    #[Test]
    public function readsTheProviderSettings(): void
    {
        $subject = new FeatureToggles(
            $this->configuration([
                'provider' => 'anthropic',
                'ollamaEndpoint' => ' http://localhost:11434 ',
                'ollamaModel' => 'llava',
                'openaiApiKey' => 'sk-openai',
                'openaiModel' => 'gpt-5',
                'anthropicApiKey' => 'sk-anthropic',
                'anthropicModel' => 'claude-x',
                'timeout' => '60',
                'customPrompt' => 'Describe it.',
                'defaultSite' => 'main',
                'suspiciousAltTextMinLength' => '8',
                'disableBuiltInImageRules' => '0',
            ]),
            $this->availability(true),
        );

        $vision = $subject->vision();
        $this->assertSame('anthropic', $vision->provider);
        $this->assertSame('http://localhost:11434', $vision->ollamaEndpoint);
        $this->assertSame('llava', $vision->ollamaModel);
        $this->assertSame('sk-openai', $vision->openaiApiKey);
        $this->assertSame('gpt-5', $vision->openaiModel);
        $this->assertSame('sk-anthropic', $vision->anthropicApiKey);
        $this->assertSame('claude-x', $vision->anthropicModel);
        $this->assertSame(60, $vision->timeout);
        $this->assertSame('Describe it.', $vision->customPrompt);
        $this->assertSame('main', $vision->defaultSite);
        $this->assertSame(8, $subject->suspiciousAltTextMinLength());
        $this->assertFalse($subject->disableBuiltInImageRules());
    }

    private function configuration(mixed $value): ExtensionConfiguration
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->with('a11y_by_default')->willReturn($value);

        return $extensionConfiguration;
    }

    private function availability(bool $gdLoaded): PhpExtensionAvailability
    {
        $availability = $this->createMock(PhpExtensionAvailability::class);
        $availability->method('isLoaded')->willReturnCallback(
            static fn(string $extension): bool => $extension === 'gd' && $gdLoaded,
        );

        return $availability;
    }
}
