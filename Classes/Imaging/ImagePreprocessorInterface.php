<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Imaging;

use TYPO3\CMS\Core\Resource\FileInterface;

/**
 * Scales an image down and encodes it in a format the vision APIs accept.
 *
 * Vision APIs bill per image token and cap the upload size, so a 6000 px photo is both slower and more expensive
 * than the 1024 px version without telling the model anything more about the picture.
 *
 * Implementations take the FAL file rather than raw bytes, so {@see FalImagePreprocessor} can hand the scaling to
 * the image processing of TYPO3 instead of loading the whole file into PHP memory.
 */
interface ImagePreprocessorInterface
{
    /**
     * @throws \FGTCLB\A11yByDefault\Exception\ImagePreparationFailedException when the image cannot be prepared
     */
    public function prepare(FileInterface $file, int $maxDimension = 1024): PreprocessedImage;
}
