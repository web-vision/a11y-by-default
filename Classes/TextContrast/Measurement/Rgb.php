<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast\Measurement;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final readonly class Rgb
{
    public function __construct(
        public int $r,
        public int $g,
        public int $b,
    ) {}

    public static function fromHex(string $hex): ?self
    {
        if (preg_match('/^#?([0-9a-f]{6})$/i', $hex, $matches) !== 1) {
            return null;
        }

        return self::fromInt((int)hexdec($matches[1]));
    }

    public static function fromInt(int $rgb): self
    {
        return new self(($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
    }

    public function toHex(): string
    {
        return sprintf('#%02X%02X%02X', $this->r, $this->g, $this->b);
    }
}
