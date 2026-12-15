<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend\PageContent;

/**
 * What a page of the type "Link" leads to.
 */
enum PageLinkType: string
{
    case Page = 'page';
    case File = 'file';
    case Email = 'email';
    case Url = 'url';
    case Telephone = 'telephone';
    case Other = 'other';
    case None = 'none';
}
