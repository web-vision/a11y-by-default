<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\TextContrast;

use FGTCLB\A11yByDefault\TextContrast\Measurement\RgbImage;
use FGTCLB\A11yByDefault\TextContrast\VisionPayload;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class VisionPayloadTest extends UnitTestCase
{
    private function image(): RgbImage
    {
        $gd = imagecreatetruecolor(40, 30);
        $this->assertNotFalse($gd);
        ob_start();
        imagepng($gd);

        return RgbImage::fromBinary((string)ob_get_clean());
    }

    #[Test]
    public function smallImageIsSentAsPng(): void
    {
        $payload = VisionPayload::fromImage($this->image());

        $this->assertSame('image/png', $payload->mimeType);
        $this->assertStringStartsWith("\x89PNG", $payload->data);
        $this->assertSame(40, $payload->width);
        $this->assertSame(30, $payload->height);
    }

    #[Test]
    public function oversizedPngFallsBackToJpeg(): void
    {
        $payload = VisionPayload::fromImage($this->image(), maxPngBytes: 1);

        $this->assertSame('image/jpeg', $payload->mimeType);
        $this->assertStringStartsWith("\xFF\xD8", $payload->data);
        $this->assertSame(40, $payload->width);
        $this->assertSame(30, $payload->height);
    }
}
