<?php

declare(strict_types=1);

use FGTCLB\A11yByDefault\Controller\AiAltTextController;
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
    // >>> a11y_by_default: AI alt text
    'a11y_by_default_generate_alt_text' => [
        'path' => '/a11y-by-default/generate-alt-text',
        'target' => AiAltTextController::class . '::generateAction',
        // Every call is billed by the vision provider; a GET would let it fire from a plain link or an image tag.
        // The route always exists and answers 404 while AI alt text is switched off.
        'methods' => ['POST'],
    ],
    // <<< a11y_by_default: AI alt text
];
