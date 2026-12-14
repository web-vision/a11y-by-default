<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast\Measurement;

final class TextLineMeasurer
{
    private const STRIP_WIDTH = 24;
    private const TOLERANCES = [40, 90, 150];
    private const TIGHT_TOLERANCES = [20, 8];
    private const SWALLOWED_SHARE = 0.9;
    private const MIN_RING_PIXELS = 10;
    private const MIN_GLYPH_PIXELS = 5;
    private const NEAR_WINDOW = 9;
    private const EDGE_WINDOW = 3;
    private const SNAP_SHARE_PERCENT = 3;
    private const PASS_RATIO = 4.5;
    private const TRANSPARENT_SHARE = 0.1;

    /**
     * The colour the model reports is an estimate; the median of the box pixels
     * closest to it is the colour the glyphs really have.
     */
    public function snapColor(RgbImage $image, Box $box, Rgb $claimed): Rgb
    {
        $pixels = $this->pixels($image, $box);
        $count = intdiv(strlen($pixels), 3);
        $n = max(1, intdiv($count * self::SNAP_SHARE_PERCENT, 100));

        $hist = array_fill(0, 195076, 0);
        for ($o = 0, $end = $count * 3; $o < $end; $o += 3) {
            $hist[$this->squaredDistance(ord($pixels[$o]), ord($pixels[$o + 1]), ord($pixels[$o + 2]), $claimed)]++;
        }

        $threshold = 0;
        $below = 0;
        foreach ($hist as $d => $histCount) {
            if ($below + $histCount >= $n) {
                $threshold = $d;
                break;
            }
            $below += $histCount;
        }
        $ties = $n - $below;

        $r = $g = $b = [];
        for ($o = 0, $end = $count * 3; $o < $end; $o += 3) {
            $pr = ord($pixels[$o]);
            $pg = ord($pixels[$o + 1]);
            $pb = ord($pixels[$o + 2]);
            $d = $this->squaredDistance($pr, $pg, $pb, $claimed);
            if ($d > $threshold || ($d === $threshold && $ties-- <= 0)) {
                continue;
            }
            $r[] = $pr;
            $g[] = $pg;
            $b[] = $pb;
        }

        return new Rgb($this->median($r), $this->median($g), $this->median($b));
    }

    public function measure(RgbImage $image, Box $box, Rgb $textColor): ?LineMeasurement
    {
        $pixels = $this->pixels($image, $box);
        $width = $box->x2 - $box->x1;
        $height = $box->y2 - $box->y1;

        $measurement = $this->firstMeasurement($pixels, $width, $height, $textColor, self::TOLERANCES);
        if ($measurement !== null) {
            return $measurement;
        }

        // Text barely lighter or darker than its background falls within the
        // first tolerance together with the background: the whole box reads
        // as glyphs, no strip has a ring, and looser passes only make it
        // worse. These are the weakest ratios of all, so tighten instead. A
        // truly uniform box stays swallowed and remains not measurable.
        if ($this->textShare($this->textMask($pixels, $textColor, self::TOLERANCES[0])) < self::SWALLOWED_SHARE) {
            return null;
        }

        return $this->firstMeasurement($pixels, $width, $height, $textColor, self::TIGHT_TOLERANCES);
    }

    public function isOnTransparentBackground(RgbImage $image, Box $box): bool
    {
        return $image->transparentShare($box) >= self::TRANSPARENT_SHARE;
    }

    /**
     * Row by row, like PIL's getdata(), so ties resolve the same way. Packed
     * as three bytes per pixel (R, G, B) for the same reason as the masks.
     */
    private function pixels(RgbImage $image, Box $box): string
    {
        $pixels = '';
        for ($y = $box->y1; $y < $box->y2; $y++) {
            for ($x = $box->x1; $x < $box->x2; $x++) {
                $pixels .= substr(pack('N', $image->colorAt($x, $y)), 1);
            }
        }

        return $pixels;
    }

    /**
     * @param list<int> $tolerances
     */
    private function firstMeasurement(string $pixels, int $width, int $height, Rgb $textColor, array $tolerances): ?LineMeasurement
    {
        foreach ($tolerances as $tolerance) {
            $ratios = $this->stripRatios($pixels, $this->textMask($pixels, $textColor, $tolerance), $width, $height, $textColor);
            if ($ratios !== []) {
                $failing = count(array_filter($ratios, static fn(float $r): bool => $r < self::PASS_RATIO));

                return new LineMeasurement(min($ratios), max($ratios), $failing / count($ratios), count($ratios));
            }
        }

        return null;
    }

    /**
     * Masks are byte strings: a PHP int array costs 16 bytes per pixel, which
     * does not fit a 4096 px image into the memory limit.
     */
    private function textMask(string $pixels, Rgb $textColor, int $tolerance): string
    {
        $count = intdiv(strlen($pixels), 3);
        $text = str_repeat("\0", $count);
        for ($i = 0, $o = 0; $i < $count; $i++, $o += 3) {
            if ((abs(ord($pixels[$o]) - $textColor->r) + abs(ord($pixels[$o + 1]) - $textColor->g) + abs(ord($pixels[$o + 2]) - $textColor->b)) <= $tolerance) {
                $text[$i] = "\1";
            }
        }

        return $text;
    }

    private function textShare(string $mask): float
    {
        return $mask === '' ? 0.0 : substr_count($mask, "\1") / strlen($mask);
    }

    /**
     * @return list<float>
     */
    private function stripRatios(string $pixels, string $text, int $width, int $height, Rgb $textColor): array
    {
        $near = $this->dilate($text, $width, $height, intdiv(self::NEAR_WINDOW, 2));
        $edge = $this->dilate($text, $width, $height, intdiv(self::EDGE_WINDOW, 2));

        $ratios = [];
        for ($sx = 0; $sx < $width; $sx += self::STRIP_WIDTH) {
            $end = min($width, $sx + self::STRIP_WIDTH);
            $r = $g = $b = [];
            $glyphs = 0;
            for ($y = 0; $y < $height; $y++) {
                $row = $y * $width;
                for ($x = $sx; $x < $end; $x++) {
                    $i = $row + $x;
                    $glyphs += ord($text[$i]);
                    if ($near[$i] === "\1" && $edge[$i] === "\0") {
                        $o = $i * 3;
                        $r[] = ord($pixels[$o]);
                        $g[] = ord($pixels[$o + 1]);
                        $b[] = ord($pixels[$o + 2]);
                    }
                }
            }
            if (count($r) < self::MIN_RING_PIXELS || $glyphs < self::MIN_GLYPH_PIXELS) {
                continue;
            }
            $ratios[] = ContrastMath::ratio($textColor, new Rgb($this->median($r), $this->median($g), $this->median($b)));
        }

        return $ratios;
    }

    /**
     * Square window, clipped at the edge. Separable: rows first, then columns.
     */
    private function dilate(string $mask, int $width, int $height, int $radius): string
    {
        $horizontal = str_repeat("\0", $width * $height);
        for ($y = 0; $y < $height; $y++) {
            $row = $y * $width;
            $count = 0;
            for ($x = 0; $x < min($width, $radius); $x++) {
                $count += ord($mask[$row + $x]);
            }
            for ($x = 0; $x < $width; $x++) {
                if ($x + $radius < $width) {
                    $count += ord($mask[$row + $x + $radius]);
                }
                if ($x - $radius - 1 >= 0) {
                    $count -= ord($mask[$row + $x - $radius - 1]);
                }
                if ($count > 0) {
                    $horizontal[$row + $x] = "\1";
                }
            }
        }

        $counts = array_fill(0, $width, 0);
        for ($y = 0; $y < min($height, $radius); $y++) {
            $row = $y * $width;
            for ($x = 0; $x < $width; $x++) {
                $counts[$x] += ord($horizontal[$row + $x]);
            }
        }
        $result = str_repeat("\0", $width * $height);
        for ($y = 0; $y < $height; $y++) {
            $row = $y * $width;
            $enter = ($y + $radius) * $width;
            $leave = ($y - $radius - 1) * $width;
            $hasEnter = $y + $radius < $height;
            $hasLeave = $y - $radius - 1 >= 0;
            for ($x = 0; $x < $width; $x++) {
                if ($hasEnter) {
                    $counts[$x] += ord($horizontal[$enter + $x]);
                }
                if ($hasLeave) {
                    $counts[$x] -= ord($horizontal[$leave + $x]);
                }
                if ($counts[$x] > 0) {
                    $result[$row + $x] = "\1";
                }
            }
        }

        return $result;
    }

    private function squaredDistance(int $r, int $g, int $b, Rgb $color): int
    {
        return ($r - $color->r) ** 2 + ($g - $color->g) ** 2 + ($b - $color->b) ** 2;
    }

    /**
     * @param array<int, int> $values
     */
    private function median(array $values): int
    {
        sort($values);

        return $values[intdiv(count($values), 2)];
    }
}
