<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Core13\Backend\PageContent;

use FGTCLB\A11yByDefault\Backend\PageContent\ShortcutTargetResolverInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Error\Http\PageNotFoundException;

#[AsAlias(ShortcutTargetResolverInterface::class)]
final class ShortcutTargetResolver implements ShortcutTargetResolverInterface
{
    /**
     * The code of the exception the core throws for a loop of shortcuts.
     */
    private const SHORTCUT_LOOP = 1294587212;

    public function resolveTarget(PageRepository $pageRepository, array $page): ?int
    {
        try {
            $target = $pageRepository->resolveShortcutPage($page, false, true);
        } catch (\Exception $exception) {
            // The core throws a runtime exception it does not declare for a loop of shortcuts.
            if (!$exception instanceof PageNotFoundException && $exception->getCode() !== self::SHORTCUT_LOOP) {
                throw $exception;
            }
            return null;
        }

        return isset($target['_SHORTCUT_ORIGINAL_PAGE_UID']) ? (int)$target['uid'] : null;
    }
}
