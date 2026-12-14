<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\Imaging;

use FGTCLB\A11yByDefault\Configuration\PhpExtensionAvailability;
use FGTCLB\A11yByDefault\Exception\ImagePreparationFailedException;
use FGTCLB\A11yByDefault\Imaging\GdImagePreprocessor;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class GdImagePreprocessorTest extends UnitTestCase
{
    /**
     * @var list<string>
     */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $temporaryFile) {
            @unlink($temporaryFile);
        }

        parent::tearDown();
    }

    private function fileWith(string $binary): FileInterface
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'a11y-gd-');
        $this->temporaryFiles[] = $path;
        file_put_contents($path, $binary);

        $file = $this->createMock(FileInterface::class);
        $file->method('getForLocalProcessing')->with(false)->willReturn($path);

        return $file;
    }

    private function subject(bool $gd = true, bool $exif = true): GdImagePreprocessor
    {
        $availability = $this->createMock(PhpExtensionAvailability::class);
        $availability->method('isLoaded')->willReturnCallback(
            static fn(string $extension): bool => match ($extension) {
                'gd' => $gd,
                'exif' => $exif,
                default => false,
            },
        );

        return new GdImagePreprocessor($availability);
    }

    /**
     * @param int<1, max> $width
     * @param int<1, max> $height
     */
    private function pngBinary(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        $this->assertNotFalse($image);

        ob_start();
        imagepng($image);
        $binary = (string)ob_get_clean();

        return $binary;
    }

    /**
     * @param int<1, max> $width
     * @param int<1, max> $height
     */
    private function transparentPngBinary(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        $this->assertNotFalse($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        imagefilledrectangle($image, 0, 0, $width, $height, (int)$transparent);

        ob_start();
        imagepng($image);
        $binary = (string)ob_get_clean();

        return $binary;
    }

    /**
     * @param int<1, max> $width
     * @param int<1, max> $height
     */
    private function jpegBinary(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        $this->assertNotFalse($image);

        ob_start();
        imagejpeg($image);
        $binary = (string)ob_get_clean();

        return $binary;
    }

    #[Test]
    public function downscalesAnImageLargerThanMaxDimAndKeepsAspectRatio(): void
    {
        $processed = $this->subject()->prepare($this->fileWith($this->pngBinary(2000, 1000)), 1024);

        $resource = imagecreatefromstring($processed->data);
        $this->assertNotFalse($resource);

        $this->assertSame(1024, imagesx($resource));
        $this->assertSame(512, imagesy($resource));

    }

    #[Test]
    public function doesNotUpscaleAnImageSmallerThanMaxDim(): void
    {
        $processed = $this->subject()->prepare($this->fileWith($this->pngBinary(100, 50)), 1024);

        $resource = imagecreatefromstring($processed->data);
        $this->assertNotFalse($resource);

        $this->assertSame(100, imagesx($resource));
        $this->assertSame(50, imagesy($resource));

    }

    #[Test]
    public function convertsNonPngInputToJpeg(): void
    {
        $processed = $this->subject()->prepare($this->fileWith($this->jpegBinary(300, 300)));

        $this->assertSame('image/jpeg', $processed->mimeType);

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $this->assertSame('image/jpeg', $finfo->buffer($processed->data));
    }

    #[Test]
    public function preservesPngFormatToKeepTransparency(): void
    {
        $processed = $this->subject()->prepare($this->fileWith($this->pngBinary(300, 300)));

        $this->assertSame('image/png', $processed->mimeType);

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $this->assertSame('image/png', $finfo->buffer($processed->data));
    }

    #[Test]
    public function preservesAlphaChannelOfATransparentPngAfterDownscaling(): void
    {
        $processed = $this->subject()->prepare($this->fileWith($this->transparentPngBinary(2000, 1000)), 1024);

        $resource = imagecreatefromstring($processed->data);
        $this->assertNotFalse($resource);

        $colorAtOrigin = imagecolorat($resource, 0, 0);
        $alpha = ($colorAtOrigin >> 24) & 0x7F;
        $this->assertSame(127, $alpha);

    }

    /**
     * imagejpeg() writes no EXIF segment at all, so a synthetic one is
     * spliced in right after the SOI marker. The exif extension has no
     * writer of its own to build this fixture with -- only exif_read_data(),
     * which is exactly what is under test here.
     */
    /**
     * @param int<1, max> $width
     * @param int<1, max> $height
     */
    private function jpegBinaryWithOrientation(int $width, int $height, int $orientation): string
    {
        $jpeg = $this->jpegBinary($width, $height);

        $tiff = 'II' . pack('v', 42) . pack('V', 8)
            . pack('v', 1)
            . pack('v', 0x0112) . pack('v', 3) . pack('V', 1) . pack('v', $orientation) . pack('v', 0)
            . pack('V', 0);
        $exifSegment = "Exif\0\0" . $tiff;
        $app1 = "\xFF\xE1" . pack('n', strlen($exifSegment) + 2) . $exifSegment;

        return substr($jpeg, 0, 2) . $app1 . substr($jpeg, 2);
    }

    /**
     * GD passes JPEG pixels through unrotated and drops the EXIF Orientation
     * tag; a portrait photo shot sideways would otherwise reach the vision
     * API landscape, and be described as such.
     */
    #[Test]
    public function rotates180DegreesForOrientation3(): void
    {
        $processed = $this->subject()->prepare($this->fileWith($this->jpegBinaryWithOrientation(300, 200, 3)));

        $resource = imagecreatefromstring($processed->data);
        $this->assertNotFalse($resource);
        // 180 degrees keeps width and height as they were.
        $this->assertSame(300, imagesx($resource));
        $this->assertSame(200, imagesy($resource));

    }

    #[Test]
    public function rotates90DegreesClockwiseForOrientation6(): void
    {
        $processed = $this->subject()->prepare($this->fileWith($this->jpegBinaryWithOrientation(300, 200, 6)));

        $resource = imagecreatefromstring($processed->data);
        $this->assertNotFalse($resource);
        // A 90 degree turn swaps width and height.
        $this->assertSame(200, imagesx($resource));
        $this->assertSame(300, imagesy($resource));

    }

    #[Test]
    public function rotates90DegreesCounterclockwiseForOrientation8(): void
    {
        $processed = $this->subject()->prepare($this->fileWith($this->jpegBinaryWithOrientation(300, 200, 8)));

        $resource = imagecreatefromstring($processed->data);
        $this->assertNotFalse($resource);
        $this->assertSame(200, imagesx($resource));
        $this->assertSame(300, imagesy($resource));

    }

    #[Test]
    public function doesNotRotateForOrientation1(): void
    {
        $processed = $this->subject()->prepare($this->fileWith($this->jpegBinaryWithOrientation(300, 200, 1)));

        $resource = imagecreatefromstring($processed->data);
        $this->assertNotFalse($resource);
        $this->assertSame(300, imagesx($resource));
        $this->assertSame(200, imagesy($resource));

    }

    #[Test]
    public function doesNotRotateAJpegWithNoExifSegmentAtAll(): void
    {
        // jpegBinary() writes no EXIF segment; exif_read_data() warns on
        // that, which is the expected, harmless case the @ in
        // applyExifOrientation() exists for.
        $processed = $this->subject()->prepare($this->fileWith($this->jpegBinary(300, 200)));

        $resource = imagecreatefromstring($processed->data);
        $this->assertNotFalse($resource);
        $this->assertSame(300, imagesx($resource));
        $this->assertSame(200, imagesy($resource));

    }

    #[Test]
    public function throwsForBinaryDataThatIsNotAnImage(): void
    {
        $this->expectException(ImagePreparationFailedException::class);

        // imagecreatefromstring() emits its own PHP warning for unrecognized
        // data before returning false; that is expected native behaviour, not
        // something under test here, so it is silenced explicitly.
        @$this->subject()->prepare($this->fileWith('this is definitely not an image'));
    }

    /**
     * @param int<1, max> $width
     * @param int<1, max> $height
     */
    private function transparentGifBinary(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        $this->assertNotFalse($image);
        $transparent = imagecolorallocate($image, 0, 0, 0);
        $this->assertNotFalse($transparent);
        imagecolortransparent($image, $transparent);
        imagefilledrectangle($image, 0, 0, $width, $height, (int)$transparent);

        ob_start();
        imagegif($image);
        $binary = (string)ob_get_clean();

        return $binary;
    }

    /**
     * A cut-out logo encoded as JPEG reaches the model as a black box, which
     * measurably degrades the description. GIF and WebP carry transparency just
     * like PNG, so they are re-encoded as PNG rather than flattened.
     */
    #[Test]
    public function keepsATransparentGifInAnAlphaCapableFormat(): void
    {
        $processed = $this->subject()->prepare($this->fileWith($this->transparentGifBinary(300, 300)));

        $this->assertSame('image/png', $processed->mimeType);

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $this->assertSame('image/png', $finfo->buffer($processed->data));
    }

    #[Test]
    public function keepsATransparentWebpInAnAlphaCapableFormat(): void
    {
        if (!function_exists('imagewebp')) {
            $this->markTestSkipped('This GD build has no WebP support.');
        }

        $image = imagecreatetruecolor(300, 300);
        $this->assertNotFalse($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        imagefilledrectangle($image, 0, 0, 300, 300, (int)$transparent);

        ob_start();
        imagewebp($image);
        $binary = (string)ob_get_clean();

        $processed = $this->subject()->prepare($this->fileWith($binary));

        $this->assertSame('image/png', $processed->mimeType);
    }

    /**
     * GD does not guarantee WebP support, it depends on how PHP was built. The guard turns an opaque "unable to
     * create image from binary data" into a message that says what is missing. A GD build with WebP support cannot
     * be made to lack it from userland, so the test only runs where it does.
     */
    #[Test]
    public function throwsAClearErrorWhenGdHasNoWebpSupport(): void
    {
        if ((imagetypes() & IMG_WEBP) !== 0) {
            $this->markTestSkipped('This GD build has WebP support, the guard cannot be reached.');
        }

        // A minimal RIFF/WEBP container is enough for finfo to detect image/webp; the guard runs before any pixel
        // data is decoded.
        $webpHeader = 'RIFF' . pack('V', 20) . 'WEBP' . 'VP8 ' . pack('V', 8) . str_repeat("\0", 8);

        $this->expectException(ImagePreparationFailedException::class);
        $this->expectExceptionMessage('WebP');

        $this->subject()->prepare($this->fileWith($webpHeader));
    }

    /**
     * Without GD the fallback cannot work. The caller gets a clean error instead of a fatal call of a missing
     * function, and the image is never read.
     */
    #[Test]
    public function reportsAMissingGdExtensionCleanly(): void
    {
        $file = $this->createMock(FileInterface::class);
        $file->expects($this->never())->method('getForLocalProcessing');

        $this->expectException(ImagePreparationFailedException::class);
        $this->expectExceptionMessage('could not be prepared');

        $this->subject(gd: false)->prepare($file);
    }

    /**
     * The original is read without the file permissions of the backend user, so a file the storage cannot hand out
     * locally is the one read error left.
     */
    #[Test]
    public function reportsAFileThatCannotBeReadCleanly(): void
    {
        $file = $this->createMock(FileInterface::class);
        $file->method('getForLocalProcessing')->willReturn(sys_get_temp_dir() . '/a11y-gd-does-not-exist.jpg');

        $this->expectException(ImagePreparationFailedException::class);
        $this->expectExceptionCode(1797324012);

        $this->subject()->prepare($file);
    }

    #[Test]
    public function leavesTheOrientationAloneWithoutTheExifExtension(): void
    {
        $processed = $this->subject(exif: false)->prepare(
            $this->fileWith($this->jpegBinaryWithOrientation(300, 200, 6)),
        );

        $resource = imagecreatefromstring($processed->data);
        $this->assertNotFalse($resource);
        $this->assertSame(300, imagesx($resource));
        $this->assertSame(200, imagesy($resource));
    }
}
