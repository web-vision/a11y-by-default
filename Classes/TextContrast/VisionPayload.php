<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast;

use FGTCLB\A11yByDefault\TextContrast\Measurement\RgbImage;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final readonly class VisionPayload
{
    public function __construct(
        public string $data,
        public string $mimeType,
        public int $width,
        public int $height,
    ) {}

    /**
     * 3.5 MB of PNG is about 4.7 MB base64 and stays under the 5 MB limit of
     * Bedrock as well as the 10 MB limit of the Claude API; photos exceed it
     * quickly as PNG.
     */
    public static function fromImage(RgbImage $image, int $maxPngBytes = 3_500_000): self
    {
        $png = $image->toPng();
        if (strlen($png) <= $maxPngBytes) {
            return new self($png, 'image/png', $image->width(), $image->height());
        }

        return new self($image->toJpeg(92), 'image/jpeg', $image->width(), $image->height());
    }
}
