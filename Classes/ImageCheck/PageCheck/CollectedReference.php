<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck;

use TYPO3\CMS\Core\Resource\FileReference;

/**
 * An image reference found on a page, together with what the editor needs to find it again: the content element
 * it belongs to, and the record that actually holds the reference (the content element itself, or an inline item
 * of it).
 */
final readonly class CollectedReference
{
    /**
     * @param list<int> $translatedTo for content of the default language: the languages a translation of the content
     *        element is rendered in, hidden and scheduled translations left out. In any other language of a site
     *        language with `fallbackType: fallback` the page shows the content element of the default language.
     */
    public function __construct(
        public FileReference $fileReference,
        public int $contentElementUid,
        public string $contentElementTitle,
        public string $contentElementType,
        public int $languageUid,
        public bool $hidden,
        public string $recordTable,
        public int $recordUid,
        public ?string $itemTitle = null,
        public array $translatedTo = [],
    ) {}
}
