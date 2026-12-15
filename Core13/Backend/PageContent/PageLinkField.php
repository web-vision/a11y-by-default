<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Core13\Backend\PageContent;

use FGTCLB\A11yByDefault\Backend\PageContent\PageLinkFieldInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(PageLinkFieldInterface::class)]
final class PageLinkField implements PageLinkFieldInterface
{
    public function linkOf(array $page): string
    {
        return trim((string)($page['url'] ?? ''));
    }
}
