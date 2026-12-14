<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
enum UnmeasurableReason: string
{
    case NO_COLOR = 'noColor';
    case NO_GLYPHS = 'noGlyphs';
    case TRANSPARENT = 'transparent';
}
