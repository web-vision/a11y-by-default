<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FileName;

enum FileNameConventionPattern: string
{
    case CAMERA = 'camera';
    case NUMERIC = 'numeric';
    case DATE = 'date';
    case HASH = 'hash';
    case GENERIC = 'generic';
}
