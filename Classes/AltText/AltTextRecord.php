<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\AltText;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The record an alt text is requested for: a stored one with its uid, or a new reference before its first save,
 * described by the file, page and language it will be saved with.
 */
#[Exclude]
final readonly class AltTextRecord
{
    public function __construct(
        public string $table,
        public int $recordUid,
        public int $fileUid,
        public int $pid,
        public int $languageUid,
    ) {}

    public function isStored(): bool
    {
        return $this->recordUid > 0;
    }
}
