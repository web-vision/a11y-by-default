<?php

declare(strict_types=1);

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use TYPO3\CMS\Core\Utility\GeneralUtility;

defined('TYPO3') or die();

(static function (): void {
    if (!GeneralUtility::makeInstance(FeatureToggles::class)->aiAltTextEnabled()) {
        return;
    }

    // Only the field wizard of the column is touched; every other property stays as the core and other extensions
    // configured it.
    $GLOBALS['TCA']['sys_file_reference']['columns']['alternative']['config']['fieldWizard']['a11yByDefaultAiAltText'] = [
        'renderType' => 'a11yByDefaultAiAltTextWizard',
    ];
})();
