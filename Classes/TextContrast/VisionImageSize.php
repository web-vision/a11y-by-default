<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast;

/**
 * Size at which Claude processes an image in its standard tier. Sending
 * exactly this size keeps the returned coordinates 1:1 with the sent pixels.
 */
final class VisionImageSize
{
    private const PATCH = 28;

    /**
     * @return array{0: int, 1: int}
     */
    public static function fit(int $width, int $height, int $maxEdge = 1568, int $maxTokens = 1568): array
    {
        if (self::fits($width, $height, $maxEdge, $maxTokens)) {
            return [$width, $height];
        }
        if ($height > $width) {
            [$fittedHeight, $fittedWidth] = self::fit($height, $width, $maxEdge, $maxTokens);

            return [$fittedWidth, $fittedHeight];
        }

        $aspect = $width / $height;
        $low = 1;
        $high = $width;
        while ($low + 1 < $high) {
            $mid = intdiv($low + $high, 2);
            if (self::fits($mid, self::heightFor($mid, $aspect), $maxEdge, $maxTokens)) {
                $low = $mid;
            } else {
                $high = $mid;
            }
        }

        return [$low, self::heightFor($low, $aspect)];
    }

    private static function heightFor(int $width, float $aspect): int
    {
        // Half-even like Python's round(), so the result matches the spike's measurements.
        return max((int)round($width / $aspect, 0, PHP_ROUND_HALF_EVEN), 1);
    }

    private static function fits(int $width, int $height, int $maxEdge, int $maxTokens): bool
    {
        $columns = (int)ceil($width / self::PATCH);
        $rows = (int)ceil($height / self::PATCH);

        return $columns * self::PATCH <= $maxEdge
            && $rows * self::PATCH <= $maxEdge
            && $columns * $rows <= $maxTokens;
    }
}
