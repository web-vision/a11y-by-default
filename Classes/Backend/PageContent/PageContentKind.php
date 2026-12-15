<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend\PageContent;

/**
 * What the frontend shows for a page: content of its own, which is checked, or nothing to check on the page itself.
 */
enum PageContentKind: string
{
    case OwnContent = 'ownContent';
    case NoFrontend = 'noFrontend';
    case Shortcut = 'shortcut';
    case ShortcutToRandomSubpage = 'shortcutToRandomSubpage';
    case MountPoint = 'mountPoint';
    case Link = 'link';
}
