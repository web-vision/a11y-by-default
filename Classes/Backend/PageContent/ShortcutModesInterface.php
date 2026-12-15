<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend\PageContent;

/**
 * The shortcut modes that differ between the core versions: TYPO3 13.4 has a shortcut to a random subpage, TYPO3 14
 * removed it and treats such a shortcut as one to the first subpage, hence one implementation per major version.
 */
interface ShortcutModesInterface
{
    public function isRandomSubpage(int $shortcutMode): bool;
}
