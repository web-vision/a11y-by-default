<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

(static function (): void {
    $newColumnsArray = [
        'tx_a11ybydefault_decorative' => [
            'exclude' => true,
            'label' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_decorative.xlf:sys_file_reference.tx_a11ybydefault_decorative',
            'description' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_decorative.xlf:sys_file_reference.tx_a11ybydefault_decorative.description',
            'onChange' => 'reload',
            'config' => [
                'type' => 'check',
                'renderType' => 'checkboxToggle',
                'default' => 0,
            ],
        ],
    ];

    ExtensionManagementUtility::addTCAcolumns('sys_file_reference', $newColumnsArray);
    ExtensionManagementUtility::addFieldsToPalette(
        'sys_file_reference',
        'imageoverlayPalette',
        'tx_a11ybydefault_decorative',
        'before:alternative',
    );

    $GLOBALS['TCA']['sys_file_reference']['columns']['alternative']['displayCond']
        = 'FIELD:tx_a11ybydefault_decorative:REQ:false';
})();
