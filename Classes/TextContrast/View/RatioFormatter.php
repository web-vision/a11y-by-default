<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast\View;

/**
 * Ratios are truncated, never rounded: 2.96 shown as "3.0" or 4.46 as "4.5"
 * would contradict the level (below 3 / below 4.5) the editor is told.
 */
final class RatioFormatter
{
    public static function format(float $ratio, string $decimalSeparator): string
    {
        // The epsilon keeps exact one-decimal values (2.3 * 10 = 22.999...) from
        // dropping a tenth.
        return number_format(floor($ratio * 10 + 1e-9) / 10, 1, $decimalSeparator, '');
    }
}
