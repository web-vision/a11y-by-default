<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

(static function (): void {
    ExtensionManagementUtility::addTCAcolumns('sys_file_reference', [
        // Display only: type "user" gets no database column on any supported core version.
        'tx_a11ybydefault_hints' => [
            'label' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_formengine.xlf:field.hints',
            'config' => [
                'type' => 'user',
                'renderType' => 'a11yByDefaultHints',
            ],
        ],
    ]);
    ExtensionManagementUtility::addFieldsToPalette(
        'sys_file_reference',
        'imageoverlayPalette',
        'tx_a11ybydefault_hints, --linebreak--',
        'before:tx_a11ybydefault_decorative',
    );
})();
