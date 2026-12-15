<?php

declare(strict_types=1);

use FGTCLB\A11yByDefault\Middleware\ContentElementMarkersForScan;

return [
    'frontend' => [
        'fgtclb/a11y-by-default/content-element-markers' => [
            'target' => ContentElementMarkersForScan::class,
            // The backend user and the page are known, the page cache has not been read yet.
            'after' => [
                'typo3/cms-frontend/backend-user-authentication',
                'typo3/cms-frontend/page-argument-validator',
            ],
            'before' => [
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
        ],
    ],
];
