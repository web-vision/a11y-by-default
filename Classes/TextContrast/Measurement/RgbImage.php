<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast\Measurement;

use FGTCLB\A11yByDefault\Exception\TextContrastImageException;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final class RgbImage
{
    /**
     * GD alpha runs from 0 (opaque) to 127 (transparent).
     */
    private const TRANSPARENT_ALPHA = 64;

    private function __construct(private readonly \GdImage $image) {}

    public static function fromBinary(string $data): self
    {
        $image = false;
        if ($data !== '') {
            set_error_handler(static fn(): bool => true);
            try {
                $image = imagecreatefromstring($data);
            } finally {
                restore_error_handler();
            }
        }
        if ($image === false) {
            throw new TextContrastImageException('The image data could not be read.', 1797261001);
        }

        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        return new self($image);
    }

    public function width(): int
    {
        return imagesx($this->image);
    }

    public function height(): int
    {
        return imagesy($this->image);
    }

    /**
     * Composed on white, because that is what the model and an editor see.
     */
    public function colorAt(int $x, int $y): int
    {
        $c = imagecolorat($this->image, $x, $y);
        $alpha = ($c >> 24) & 0x7F;
        if ($alpha === 0) {
            return $c & 0xFFFFFF;
        }

        $opacity = (127 - $alpha) / 127;
        $white = 255 * (1 - $opacity);
        $r = (int)round((($c >> 16) & 0xFF) * $opacity + $white);
        $g = (int)round((($c >> 8) & 0xFF) * $opacity + $white);
        $b = (int)round(($c & 0xFF) * $opacity + $white);

        return ($r << 16) | ($g << 8) | $b;
    }

    public function transparentShare(Box $box): float
    {
        $area = ($box->x2 - $box->x1) * ($box->y2 - $box->y1);
        if ($area <= 0) {
            return 0.0;
        }

        $transparent = 0;
        for ($y = $box->y1; $y < $box->y2; $y++) {
            for ($x = $box->x1; $x < $box->x2; $x++) {
                if (((imagecolorat($this->image, $x, $y) >> 24) & 0x7F) >= self::TRANSPARENT_ALPHA) {
                    $transparent++;
                }
            }
        }

        return $transparent / $area;
    }

    public function resizedTo(int $width, int $height): self
    {
        $scaled = imagescale($this->image, $width, $height, IMG_BICUBIC);
        if ($scaled === false) {
            throw new TextContrastImageException('The image could not be resized.', 1797261002);
        }
        imagealphablending($scaled, false);
        imagesavealpha($scaled, true);

        return new self($scaled);
    }

    public function toPng(): string
    {
        ob_start();
        imagepng($this->flattened());

        return (string)ob_get_clean();
    }

    public function toJpeg(int $quality): string
    {
        ob_start();
        imagejpeg($this->flattened(), null, $quality);

        return (string)ob_get_clean();
    }

    private function flattened(): \GdImage
    {
        $flat = imagecreatetruecolor(max(1, $this->width()), max(1, $this->height()));
        if ($flat === false) {
            throw new TextContrastImageException('The image could not be flattened.', 1797261003);
        }
        imagefill($flat, 0, 0, (int)imagecolorallocate($flat, 255, 255, 255));
        imagealphablending($flat, true);
        imagecopy($flat, $this->image, 0, 0, 0, 0, $this->width(), $this->height());

        return $flat;
    }
}
