<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\AltText;

use FGTCLB\A11yByDefault\AltText\AltTextPromptBuilder;
use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Configuration\PhpExtensionAvailability;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Localization\Locale;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class AltTextPromptBuilderTest extends UnitTestCase
{
    /**
     * FeatureToggles is final, so the real service is built around a mocked
     * ExtensionConfiguration instead of being mocked itself.
     *
     * @param array<string, mixed> $config
     */
    private function extConfig(array $config): FeatureToggles
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->with('a11y_by_default')->willReturn($config);

        return new FeatureToggles($extensionConfiguration, $this->createStub(PhpExtensionAvailability::class));
    }

    private function siteLanguage(string $languageCode): SiteLanguage
    {
        $language = $this->createMock(SiteLanguage::class);
        $language->method('getLocale')->willReturn(new Locale($languageCode));

        return $language;
    }

    #[Test]
    public function returnsTheCustomPromptWhenOneIsConfigured(): void
    {
        $builder = new AltTextPromptBuilder($this->extConfig(['customPrompt' => 'Describe this in five words.']));

        $this->assertSame('Describe this in five words.', $builder->build());
    }

    #[Test]
    public function fallsBackToTheDefaultBitvAlignedPromptWhenNoCustomPromptIsConfigured(): void
    {
        $builder = new AltTextPromptBuilder($this->extConfig([]));

        $prompt = $builder->build();

        $this->assertStringContainsString('BITV 2.0', $prompt);
        $this->assertStringContainsString('150 characters', $prompt);
        $this->assertStringContainsString('Image of', $prompt);
        $this->assertStringContainsString('Picture of', $prompt);
        $this->assertStringContainsString('file name', $prompt);
    }

    #[Test]
    public function treatsABlankCustomPromptAsNotConfigured(): void
    {
        $builder = new AltTextPromptBuilder($this->extConfig(['customPrompt' => '   ']));

        $this->assertStringContainsString('BITV 2.0', $builder->build());
    }

    #[Test]
    public function appendsALanguageInstructionWhenALanguageIsGiven(): void
    {
        $builder = new AltTextPromptBuilder($this->extConfig([]));

        $prompt = $builder->build($this->siteLanguage('de'));

        $this->assertStringContainsString('ISO 639-1 code "de"', $prompt);
    }

    #[Test]
    public function doesNotAppendALanguageInstructionWhenNoLanguageIsGiven(): void
    {
        $builder = new AltTextPromptBuilder($this->extConfig([]));

        $this->assertStringNotContainsString('ISO 639-1', $builder->build());
    }

    /**
     * A short custom prompt (recommended in docs/ollama-ddev.md for small
     * models) must not silently drop language control -- previously it did,
     * because build() returned the custom prompt before the language
     * instruction was appended.
     */
    #[Test]
    public function appendsTheLanguageInstructionEvenWithACustomPromptConfigured(): void
    {
        $builder = new AltTextPromptBuilder($this->extConfig(['customPrompt' => 'Describe this in five words.']));

        $prompt = $builder->build($this->siteLanguage('de'));

        $this->assertStringStartsWith('Describe this in five words.', $prompt);
        $this->assertStringContainsString('ISO 639-1 code "de"', $prompt);
    }

    #[Test]
    public function treatsExtensionConfigurationExceptionsAsNoCustomPromptConfigured(): void
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willThrowException(new \RuntimeException('not configured', 1797253456));

        $builder = new AltTextPromptBuilder(new FeatureToggles($extensionConfiguration, $this->createStub(PhpExtensionAvailability::class)));

        $this->assertStringContainsString('BITV 2.0', $builder->build());
    }
}
