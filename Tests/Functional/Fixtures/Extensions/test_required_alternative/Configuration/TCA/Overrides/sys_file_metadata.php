<?php

declare(strict_types=1);

use FGTCLB\FileRequiredAttributes\Utility\RequiredColumnsUtility;
use TYPO3\CMS\Core\Resource\FileType;

defined('TYPO3') or die();

(static function (): void {
    RequiredColumnsUtility::register(
        'alternative',
        [
            FileType::IMAGE->value,
        ]
    );
})();
