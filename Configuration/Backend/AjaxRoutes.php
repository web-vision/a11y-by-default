<?php

declare(strict_types=1);

use FGTCLB\A11yByDefault\Controller\PageIssuesController;

return [
    // Image checks: findings of the image data of a page
    'a11y_by_default_page_issues' => [
        'path' => '/a11y-by-default/page-issues',
        'target' => PageIssuesController::class . '::issuesAction',
        // Read-only: it lists findings, it never changes data.
        'methods' => ['GET'],
    ],
    // End of image checks
];
