<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Core14\Backend\PageContent;

use FGTCLB\A11yByDefault\Backend\PageContent\PageLinkFieldInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Core\LinkHandling\TypoLinkCodecService;

#[AsAlias(PageLinkFieldInterface::class)]
final class PageLinkField implements PageLinkFieldInterface
{
    public function __construct(
        private readonly TypoLinkCodecService $typoLinkCodecService,
    ) {}

    public function linkOf(array $page): string
    {
        return trim($this->typoLinkCodecService->decode((string)($page['link'] ?? ''))['url']);
    }
}
