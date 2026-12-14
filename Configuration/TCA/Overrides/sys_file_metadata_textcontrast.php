<?php

declare(strict_types=1);

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

defined('TYPO3') or die();

(static function (): void {
    // The configured switch, not the effective one: with the switch on and GD missing the element still renders, to
    // tell administrators why there is no contrast check. Everyone else sees nothing, the element decides.
    if (!GeneralUtility::makeInstance(FeatureToggles::class)->textContrastConfigured()) {
        return;
    }

    // Display only: type "user" gets no database column on any supported version.
    ExtensionManagementUtility::addTCAcolumns('sys_file_metadata', [
        'tx_a11ybydefault_text_contrast' => [
            'label' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_textcontrast.xlf:textContrast.title',
            'config' => [
                'type' => 'user',
                'renderType' => 'a11yByDefaultTextContrast',
            ],
        ],
    ]);
    // The core only defines the catch-all type 1, EXT:filemetadata adds type 2 for images. Where it is not installed,
    // type 2 falls back to the catch-all, so the field has a place to go; an existing entry is left as it is.
    $GLOBALS['TCA']['sys_file_metadata']['types'][2]['showitem']
        ??= $GLOBALS['TCA']['sys_file_metadata']['types'][1]['showitem'];
    // Images only (type 2), so the field does not sit in the form of every PDF and video just to render nothing.
    ExtensionManagementUtility::addToAllTCAtypes(
        'sys_file_metadata',
        'tx_a11ybydefault_text_contrast',
        '2',
        'before:alternative',
    );
})();
