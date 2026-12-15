<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend\PageContent;

use TYPO3\CMS\Core\Domain\Repository\PageRepository;

/**
 * Resolves the target of a shortcut the way the frontend does, chains of shortcuts included. The core method differs
 * between the core versions in its signature and in the exceptions it throws, hence one implementation per major
 * version.
 */
interface ShortcutTargetResolverInterface
{
    /**
     * @param array<string, mixed> $page the shortcut page
     * @return int|null the page the shortcut leads to, null when the frontend finds none
     */
    public function resolveTarget(PageRepository $pageRepository, array $page): ?int;
}
