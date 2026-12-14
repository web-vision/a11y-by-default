<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Configuration;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FeatureTogglesTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    #[Test]
    public function theTemplateDefaultsKeepEveryFeatureOff(): void
    {
        $subject = $this->get(FeatureToggles::class);

        $this->assertFalse($subject->aiAltTextEnabled());
        $this->assertFalse($subject->textContrastEnabled());
        $this->assertFalse($subject->fileNameCheckEnabled());
        $this->assertTrue($subject->disableBuiltInImageRules());
        $this->assertSame(5, $subject->suspiciousAltTextMinLength());
        $this->assertSame('claude-sonnet-5-5', $subject->vision()->anthropicModel);
    }

    #[Test]
    public function theNestedFeatureKeysResolveFromTheExtensionConfiguration(): void
    {
        $configuration = $this->get(ExtensionConfiguration::class)->get('a11y_by_default');

        $this->assertIsArray($configuration['features']);
        $this->assertArrayHasKey('aiAltText', $configuration['features']);
        $this->assertArrayHasKey('textContrast', $configuration['features']);
        $this->assertArrayHasKey('fileNameCheck', $configuration['features']);
    }

    #[Test]
    public function aSwitchedFeatureIsReportedOn(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['a11y_by_default']['features']['aiAltText'] = '1';
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['a11y_by_default']['features']['fileNameCheck'] = '1';
        $subject = $this->get(FeatureToggles::class);

        $this->assertTrue($subject->aiAltTextEnabled());
        $this->assertTrue($subject->fileNameCheckEnabled());
        $this->assertFalse($subject->textContrastEnabled());
    }
}
