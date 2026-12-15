<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Core14\Backend\PageContent;

use FGTCLB\A11yByDefault\Backend\PageContent\ShortcutTargetResolverInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Error\Http\PageNotFoundException;
use TYPO3\CMS\Core\Exception\Page\PageNotFoundException as PageReferenceNotFoundException;

#[AsAlias(ShortcutTargetResolverInterface::class)]
final class ShortcutTargetResolver implements ShortcutTargetResolverInterface
{
    public function resolveTarget(PageRepository $pageRepository, array $page): ?int
    {
        try {
            $target = $pageRepository->resolveShortcutPage($page, true);
        } catch (PageNotFoundException | PageReferenceNotFoundException) {
            // A missing target, a loop or a chain too long to follow.
            return null;
        }

        return isset($target['_SHORTCUT_ORIGINAL_PAGE_UID']) ? (int)$target['uid'] : null;
    }
}
