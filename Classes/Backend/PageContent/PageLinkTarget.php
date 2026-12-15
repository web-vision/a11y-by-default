<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend\PageContent;

/**
 * The target of a page of the type "Link". The value is what an editor recognises: the file name, the e-mail
 * address, the address or the telephone number; for a page and for a link of another kind it is the stored link.
 */
final readonly class PageLinkTarget
{
    public function __construct(
        public PageLinkType $type,
        public string $value = '',
    ) {}
}
