<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Features;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * With AI alt text, text contrast and the file name check switched off, nothing of them may exist in the backend.
 * Every package that adds one of these features extends this class with its own assertions.
 */
final class FeaturesOffTest extends FunctionalTestCase
{
    /**
     * Added by the core from `ctrl`, not part of the table's TCA file.
     */
    private const CTRL_COLUMNS = ['hidden', 'sys_language_uid', 'l10n_parent', 'l10n_diffsource'];

    protected array $testExtensionsToLoad = ['a11y_by_default'];

    #[Test]
    public function allSwitchedFeaturesAreOffByDefault(): void
    {
        $subject = $this->get(FeatureToggles::class);

        $this->assertFalse($subject->aiAltTextEnabled());
        $this->assertFalse($subject->textContrastEnabled());
        $this->assertFalse($subject->fileNameCheckEnabled());
    }

    #[Test]
    public function sysFileReferenceIsTheCoreTcaPlusTheAlwaysActiveColumns(): void
    {
        $coreTca = require dirname(__DIR__, 3) . '/.Build/vendor/typo3/cms-core/Configuration/TCA/sys_file_reference.php';
        $tca = $GLOBALS['TCA']['sys_file_reference'];

        $addedColumns = array_diff(array_keys($tca['columns']), array_keys($coreTca['columns']), self::CTRL_COLUMNS);
        // The decorative flag and the findings hint have no switch: they belong to the always active checks.
        $this->assertSame(['tx_a11ybydefault_decorative', 'tx_a11ybydefault_hints'], array_values($addedColumns));

        unset($tca['columns']['tx_a11ybydefault_decorative'], $tca['columns']['tx_a11ybydefault_hints'], $tca['columns']['alternative']['displayCond']);
        $tca['palettes']['imageoverlayPalette']['showitem'] = str_replace(
            ['tx_a11ybydefault_hints, --linebreak--, ', 'tx_a11ybydefault_decorative, '],
            '',
            $tca['palettes']['imageoverlayPalette']['showitem'],
        );
        $this->assertStringNotContainsString('a11y', (string)json_encode($tca));
    }

    #[Test]
    public function sysFileMetadataHasNothingOfTheSwitchedFeatures(): void
    {
        $coreTca = require dirname(__DIR__, 3) . '/.Build/vendor/typo3/cms-core/Configuration/TCA/sys_file_metadata.php';
        $tca = $GLOBALS['TCA']['sys_file_metadata'];

        $addedColumns = array_diff(array_keys($tca['columns']), array_keys($coreTca['columns']), self::CTRL_COLUMNS);
        $this->assertSame([], array_values($addedColumns));
        $this->assertStringNotContainsString('a11y', (string)json_encode($tca));
    }

    #[Test]
    public function noJavaScriptModuleOfTheSwitchedFeaturesIsRegistered(): void
    {
        $modules = require dirname(__DIR__, 3) . '/Configuration/JavaScriptModules.php';

        $this->assertSame(['@fgtclb/a11y-by-default/'], array_keys($modules['imports']));
    }
}
