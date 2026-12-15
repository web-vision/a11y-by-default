<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Core13\Backend\PageContent;

use FGTCLB\A11yByDefault\Backend\PageContent\ShortcutModesInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;

#[AsAlias(ShortcutModesInterface::class)]
final class ShortcutModes implements ShortcutModesInterface
{
    public function isRandomSubpage(int $shortcutMode): bool
    {
        return $shortcutMode === PageRepository::SHORTCUT_MODE_RANDOM_SUBPAGE;
    }
}
