<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Core14\Backend\PageContent;

use FGTCLB\A11yByDefault\Backend\PageContent\ShortcutModesInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(ShortcutModesInterface::class)]
final class ShortcutModes implements ShortcutModesInterface
{
    public function isRandomSubpage(int $shortcutMode): bool
    {
        return false;
    }
}
