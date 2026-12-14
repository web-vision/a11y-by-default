<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\AltText;

use Symfony\Component\DependencyInjection\Attribute\Exclude;
use TYPO3\CMS\Core\Resource\File;

/**
 * The image an alt text is requested for, with the record it belongs to.
 */
#[Exclude]
final readonly class ResolvedAltTextRequest
{
    public function __construct(
        public File $file,
        public string $table,
        public int $recordUid,
        public int $languageUid,
        public int $pid,
    ) {}
}
