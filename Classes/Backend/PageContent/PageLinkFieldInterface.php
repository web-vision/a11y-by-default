<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend\PageContent;

/**
 * The stored target of a page of the type "Link". TYPO3 13.4 keeps it in the field "url", TYPO3 14 in the typolink
 * field "link", hence one implementation per major version.
 */
interface PageLinkFieldInterface
{
    /**
     * @param array<string, mixed> $page the page record
     * @return string the link without target, class and title, empty when none is stored
     */
    public function linkOf(array $page): string;
}
