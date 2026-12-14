<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Imaging;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\ProcessedFile;

/**
 * Scales the image through the file processing of TYPO3. This is the default, because the scaling happens in
 * ImageMagick or GraphicsMagick outside the PHP process and TYPO3 caches the result, so generating alt text for
 * the same image twice costs one conversion. When the processing fails or did not happen, the
 * {@see GdImagePreprocessor} takes over.
 */
#[AsAlias(ImagePreprocessorInterface::class)]
final class FalImagePreprocessor implements ImagePreprocessorInterface
{
    /**
     * Formats every supported vision API accepts as they are. Anything else is converted to JPEG.
     */
    private const VISION_SAFE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    public function __construct(
        #[Autowire(service: GdImagePreprocessor::class)]
        private readonly ImagePreprocessorInterface $fallback,
    ) {}

    public function prepare(FileInterface $file, int $maxDimension = 1024): PreprocessedImage
    {
        $original = $file instanceof FileReference ? $file->getOriginalFile() : $file;
        if (!$original instanceof File) {
            return $this->fallback->prepare($file, $maxDimension);
        }

        $instructions = [
            'maxWidth' => $maxDimension,
            'maxHeight' => $maxDimension,
        ];
        if (!$this->isVisionSafe($original->getMimeType())) {
            $instructions['fileExtension'] = 'jpg';
        }

        try {
            $processed = $original->process(ProcessedFile::CONTEXT_IMAGECROPSCALEMASK, $instructions);
            // Read once: on a processed file this hits the file system.
            $contents = $processed->getContents();
        } catch (\Throwable) {
            return $this->fallback->prepare($file, $maxDimension);
        }

        if ($contents === '' || !$this->isScaledAndSupported($processed, $maxDimension)) {
            return $this->fallback->prepare($file, $maxDimension);
        }

        return new PreprocessedImage($contents, $processed->getMimeType());
    }

    /**
     * A missing or disabled graphics processor is no error in TYPO3: the resize silently keeps the original
     * dimensions and the processed file points at the untouched original. Sending a full-size original to a vision
     * API is what this class exists to prevent, so an unscaled or still unsupported result counts as "processing
     * did not happen".
     */
    private function isScaledAndSupported(ProcessedFile $processed, int $maxDimension): bool
    {
        if (!$this->isVisionSafe($processed->getMimeType())) {
            return false;
        }

        $width = (int)$processed->getProperty('width');
        $height = (int)$processed->getProperty('height');

        // Unknown dimensions mean TYPO3 could not read the image.
        if ($width <= 0 || $height <= 0) {
            return false;
        }

        return $width <= $maxDimension && $height <= $maxDimension;
    }

    private function isVisionSafe(string $mimeType): bool
    {
        return in_array(strtolower($mimeType), self::VISION_SAFE_MIME_TYPES, true);
    }
}
