<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck;

enum CheckScope: string
{
    /**
     * The rule judges one use of an image, a `sys_file_reference`.
     */
    case REFERENCE = 'reference';

    /**
     * The rule judges the file itself, wherever it is used.
     */
    case FILE = 'file';
}
