<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast\Measurement;

final class ContrastMath
{
    public static function relativeLuminance(Rgb $c): float
    {
        return 0.2126 * self::linear($c->r) + 0.7152 * self::linear($c->g) + 0.0722 * self::linear($c->b);
    }

    public static function ratio(Rgb $a, Rgb $b): float
    {
        $first = self::relativeLuminance($a);
        $second = self::relativeLuminance($b);

        return (max($first, $second) + 0.05) / (min($first, $second) + 0.05);
    }

    private static function linear(int $channel): float
    {
        $v = $channel / 255;

        return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    }
}
