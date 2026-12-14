<?php

declare(strict_types=1);

use FGTCLB\A11yByDefault\Configuration\ExtensionSettings;
use FGTCLB\A11yByDefault\Controller\A11yController;

return [
    'web_a11y_by_default' => [
        'parent' => 'web',
        'position' => ['after' => 'web_layout'],
        'access' => 'user',
        // Every integration of the extension follows the access to this module, so the switch opens all of them to
        // the workspaces. Switched on, it inherits from `web` like the Page module: `*` would also admit a user
        // without access to any workspace, whom the core keeps out of the live content.
        'workspaces' => ExtensionSettings::fromArray(
            (array)($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['a11y_by_default'] ?? [])
        )->workspaces ? '' : 'live',
        'iconIdentifier' => 'tx_a11y_by_default-module',
        'path' => '/module/web/a11y-by-default',
        'moduleData' => [
            'language' => 0,
        ],
        'labels' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_mod.xlf',
        'templateRootPaths' => ['EXT:a11y_by_default/Resources/Private/Templates/'],
        'partialRootPaths' => ['EXT:a11y_by_default/Resources/Private/Partials/'],
        'layoutRootPaths' => ['EXT:a11y_by_default/Resources/Private/Layouts/'],
        'routes' => [
            '_default' => [
                'target' => A11yController::class . '::index',
            ],
        ],
    ],
];
