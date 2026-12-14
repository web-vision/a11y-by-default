<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

(static function (): void {
    $newColumnsArray = [
        'tx_a11ybydefault_decorative' => [
            // No exclude field on purpose: an editor without the field would save the reference without the
            // toggle, and the reference would count as not decorative. Access follows the table.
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
