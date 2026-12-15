<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend\PageContent;

/**
 * Where the content of a page comes from, as resolved by {@see PageContentSourceResolver}. Only a page with content
 * of its own is scanned; for the others the target page names the page that has the content, where it is known.
 */
final readonly class PageContentSource
{
    public function __construct(
        public PageContentKind $kind,
        public ?int $targetPageId = null,
        public ?PageLinkTarget $link = null,
    ) {}

    public function isScannable(): bool
    {
        return $this->kind === PageContentKind::OwnContent;
    }
}
