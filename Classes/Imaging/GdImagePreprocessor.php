<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Imaging;

use FGTCLB\A11yByDefault\Configuration\PhpExtensionAvailability;
use FGTCLB\A11yByDefault\Exception\ImagePreparationFailedException;
use TYPO3\CMS\Core\Resource\FileInterface;

/**
 * Scales and re-encodes the image with PHP GD, entirely inside PHP memory.
 *
 * This is the fallback behind {@see FalImagePreprocessor}, used where TYPO3 has no graphics processor. It needs the
 * PHP extension GD; without it the image cannot be prepared and the caller gets a clean
 * {@see ImagePreparationFailedException} instead of a fatal error from a missing function. Decoding turns the file
 * into an uncompressed truecolor bitmap, roughly 96 MB for a 6000x4000 photo, which is why it is not the first
 * choice for a batch run.
 */
final class GdImagePreprocessor implements ImagePreprocessorInterface
{
    /**
     * Source formats that can carry transparency. All of them are re-encoded as PNG, which every vision API
     * accepts and which is the one output format GD writes with a reliable alpha channel.
     */
    private const ALPHA_CAPABLE_MIME_TYPES = ['image/png', 'image/webp', 'image/gif'];

    public function __construct(
        private readonly PhpExtensionAvailability $phpExtensionAvailability,
    ) {}

    public function prepare(FileInterface $file, int $maxDimension = 1024): PreprocessedImage
    {
        if (!$this->phpExtensionAvailability->isLoaded('gd')) {
            throw new ImagePreparationFailedException(
                'The image could not be prepared: neither the image processing of TYPO3 nor the PHP extension GD is available.',
                1797253394,
            );
        }

        // Read like the image processing of the core, without the file permissions of the backend user: an editor
        // may have the image of a reference described on a page it edits, wherever the file lies.
        $rawImageData = @file_get_contents($file->getForLocalProcessing(false));
        if ($rawImageData === false) {
            throw new ImagePreparationFailedException('The image could not be prepared: the file cannot be read.', 1797324012);
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($rawImageData);
        // WebP with an alpha channel is common in FAL, and transparent GIFs still turn up. Encoding either as JPEG
        // turns transparency black, so a cut-out logo would reach the model as a black box.
        $shouldPreserveAlpha = in_array($mimeType, self::ALPHA_CAPABLE_MIME_TYPES, true);

        // GD does not guarantee WebP support, it depends on how PHP was built. Checking here turns an opaque
        // "unable to create image from binary data" into a message that says what is missing.
        if ($mimeType === 'image/webp' && (imagetypes() & IMG_WEBP) === 0) {
            throw new ImagePreparationFailedException(
                'The image could not be prepared: the GD build of this PHP installation has no WebP support. '
                . 'Configure a graphics processor (ImageMagick or GraphicsMagick) so the image processing of TYPO3 handles WebP.',
                1797253395,
            );
        }

        $sourceImage = @imagecreatefromstring($rawImageData);
        if ($sourceImage === false) {
            throw new ImagePreparationFailedException('The image could not be prepared: GD cannot read the image data.', 1797253396);
        }

        if ($mimeType === 'image/jpeg') {
            $sourceImage = $this->applyExifOrientation($sourceImage, $rawImageData);
        }

        $originalWidth = imagesx($sourceImage);
        $originalHeight = imagesy($sourceImage);

        $scaleFactor = min($maxDimension / $originalWidth, $maxDimension / $originalHeight, 1.0);
        $scaledWidth = max(1, (int)round($originalWidth * $scaleFactor));
        $scaledHeight = max(1, (int)round($originalHeight * $scaleFactor));

        $imageToEncode = $sourceImage;
        if ($scaleFactor < 1.0) {
            $resampledImage = imagecreatetruecolor($scaledWidth, $scaledHeight);
            if ($resampledImage === false) {
                throw new ImagePreparationFailedException('The image could not be prepared: GD cannot allocate the scaled image.', 1797253397);
            }
            if ($shouldPreserveAlpha) {
                imagealphablending($resampledImage, false);
                imagesavealpha($resampledImage, true);
                $transparentColor = imagecolorallocatealpha($resampledImage, 0, 0, 0, 127);
                imagefilledrectangle($resampledImage, 0, 0, $scaledWidth, $scaledHeight, (int)$transparentColor);
            }
            imagecopyresampled(
                $resampledImage,
                $sourceImage,
                0,
                0,
                0,
                0,
                $scaledWidth,
                $scaledHeight,
                $originalWidth,
                $originalHeight,
            );
            $imageToEncode = $resampledImage;
        }

        ob_start();
        if ($shouldPreserveAlpha) {
            imagesavealpha($imageToEncode, true);
            imagepng($imageToEncode, null, 6);
            $outputMimeType = 'image/png';
        } else {
            imagejpeg($imageToEncode, null, 85);
            $outputMimeType = 'image/jpeg';
        }

        return new PreprocessedImage((string)ob_get_clean(), $outputMimeType);
    }

    /**
     * A camera's rotation usually lives only in the EXIF Orientation tag, not in the pixels. The backend and
     * browsers honour it, GD does not: without this, a portrait photo shot sideways reaches the vision API
     * landscape, and the model describes it as such. Without the PHP extension exif the image goes as it is.
     *
     * Only the orientations 3, 6 and 8 (a plain 180, 90 or -90 degree rotation) are handled.
     */
    private function applyExifOrientation(\GdImage $sourceImage, string $rawImageData): \GdImage
    {
        if (!$this->phpExtensionAvailability->isLoaded('exif')) {
            return $sourceImage;
        }

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return $sourceImage;
        }
        fwrite($stream, $rawImageData);
        rewind($stream);
        // exif_read_data() warns on data it cannot parse, for example a JPEG without any EXIF segment. That is
        // an expected, harmless case here.
        $exif = @exif_read_data($stream);
        fclose($stream);

        $orientation = is_array($exif) ? (int)($exif['Orientation'] ?? 1) : 1;
        $rotationDegrees = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($rotationDegrees === 0) {
            return $sourceImage;
        }

        $rotatedImage = imagerotate($sourceImage, $rotationDegrees, 0);

        return $rotatedImage === false ? $sourceImage : $rotatedImage;
    }
}
