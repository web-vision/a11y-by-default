<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast\Measurement;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * x2 and y2 are exclusive.
 */
#[Exclude]
final readonly class Box
{
    public function __construct(
        public int $x1,
        public int $y1,
        public int $x2,
        public int $y2,
    ) {}

    public static function fromArray(mixed $value): ?self
    {
        if (!is_array($value) || count($value) !== 4) {
            return null;
        }
        $values = array_values($value);
        foreach ($values as $item) {
            if (!is_int($item)) {
                return null;
            }
        }

        return new self($values[0], $values[1], $values[2], $values[3]);
    }

    public function clampTo(int $width, int $height): ?self
    {
        $x1 = max(0, min($this->x1, $this->x2));
        $x2 = min($width, max($this->x1, $this->x2));
        $y1 = max(0, min($this->y1, $this->y2));
        $y2 = min($height, max($this->y1, $this->y2));

        if ($x2 - $x1 < 2 || $y2 - $y1 < 2) {
            return null;
        }

        return new self($x1, $y1, $x2, $y2);
    }

    /**
     * @return list<int>
     */
    public function toArray(): array
    {
        return [$this->x1, $this->y1, $this->x2, $this->y2];
    }

    /**
     * Integer arithmetic on purpose: float rounding would shift edges by a pixel.
     */
    public function scaledTo(int $fromWidth, int $fromHeight, int $toWidth, int $toHeight, int $padding): ?self
    {
        return (new self(
            intdiv($this->x1 * $toWidth, $fromWidth) - $padding,
            intdiv($this->y1 * $toHeight, $fromHeight) - $padding,
            intdiv($this->x2 * $toWidth + $fromWidth - 1, $fromWidth) + $padding,
            intdiv($this->y2 * $toHeight + $fromHeight - 1, $fromHeight) + $padding,
        ))->clampTo($toWidth, $toHeight);
    }
}
