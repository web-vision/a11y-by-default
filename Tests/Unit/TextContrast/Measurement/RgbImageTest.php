<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\TextContrast\Measurement;

use FGTCLB\A11yByDefault\TextContrast\Measurement\Box;
use FGTCLB\A11yByDefault\TextContrast\Measurement\RgbImage;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class RgbImageTest extends UnitTestCase
{
    /**
     * @param list<array{int, int, int, int}> $transparentRects x, y, width, height
     */
    private function pngWithTransparency(int $width, int $height, array $transparentRects = [], int $alpha = 127): string
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        $this->assertNotFalse($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $opaque = imagecolorallocatealpha($image, 0, 0, 0, 0);
        $clear = imagecolorallocatealpha($image, 0, 0, 0, max(0, min(127, $alpha)));
        $this->assertNotFalse($opaque);
        $this->assertNotFalse($clear);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $opaque);
        foreach ($transparentRects as [$x, $y, $w, $h]) {
            imagefilledrectangle($image, $x, $y, $x + $w - 1, $y + $h - 1, $clear);
        }
        ob_start();
        imagepng($image);

        return (string)ob_get_clean();
    }

    #[Test]
    public function unreadableDataThrows(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1797261001);

        RgbImage::fromBinary('nope');
    }

    #[Test]
    public function fullyTransparentPixelIsWhite(): void
    {
        $image = RgbImage::fromBinary($this->pngWithTransparency(4, 4, [[0, 0, 4, 4]]));

        $this->assertSame(0xFFFFFF, $image->colorAt(1, 1));
    }

    #[Test]
    public function halfTransparentBlackIsComposedOnWhite(): void
    {
        $image = RgbImage::fromBinary($this->pngWithTransparency(4, 4, [[0, 0, 4, 4]], 64));
        $color = $image->colorAt(2, 2);

        foreach ([16, 8, 0] as $shift) {
            $this->assertEqualsWithDelta(0x80, ($color >> $shift) & 0xFF, 1);
        }
    }

    #[Test]
    public function transparentShareCountsTransparentPixels(): void
    {
        $image = RgbImage::fromBinary($this->pngWithTransparency(10, 10, [[0, 0, 10, 2]]));

        $this->assertEqualsWithDelta(0.2, $image->transparentShare(new Box(0, 0, 10, 10)), 1e-9);
    }

    #[Test]
    public function opaqueImageHasNoTransparency(): void
    {
        $image = RgbImage::fromBinary($this->pngWithTransparency(10, 10));

        $this->assertSame(0.0, $image->transparentShare(new Box(0, 0, 10, 10)));
    }

    #[Test]
    public function resizeKeepsTransparency(): void
    {
        $image = RgbImage::fromBinary($this->pngWithTransparency(20, 20, [[0, 0, 20, 20]]));
        $resized = $image->resizedTo(10, 5);

        $this->assertSame(10, $resized->width());
        $this->assertSame(5, $resized->height());
        $this->assertSame(1.0, $resized->transparentShare(new Box(0, 0, 10, 5)));
    }

    #[Test]
    public function pngExportIsFlattenedOnWhite(): void
    {
        $image = RgbImage::fromBinary($this->pngWithTransparency(12, 8, [[0, 0, 12, 4]]));
        $roundTrip = RgbImage::fromBinary($image->toPng());

        $this->assertSame(12, $roundTrip->width());
        $this->assertSame(8, $roundTrip->height());
        $this->assertSame(0.0, $roundTrip->transparentShare(new Box(0, 0, 12, 8)));
        $this->assertSame(0xFFFFFF, $roundTrip->colorAt(0, 0));
    }

    #[Test]
    public function jpegExportHasMagicBytesAndSize(): void
    {
        $image = RgbImage::fromBinary($this->pngWithTransparency(12, 8));
        $jpeg = $image->toJpeg(92);

        $this->assertStringStartsWith("\xFF\xD8\xFF", $jpeg);
        $roundTrip = RgbImage::fromBinary($jpeg);
        $this->assertSame(12, $roundTrip->width());
        $this->assertSame(8, $roundTrip->height());
    }
}
