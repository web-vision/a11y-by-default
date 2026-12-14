<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast;

use FGTCLB\A11yByDefault\Imaging\ImagePreprocessorInterface;
use FGTCLB\A11yByDefault\TextContrast\Measurement\RgbImage;
use FGTCLB\A11yByDefault\TextContrast\Measurement\TextLineMeasurer;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Resource\File;

/**
 * The model only locates text; every number comes from measuring pixels.
 * Nothing is stored unless the whole run succeeds, so a failed analysis
 * keeps the previous result.
 */
final class TextContrastAnalyzer
{
    public const MEASURE_MAX_EDGE = 4096;

    /**
     * Rounding while scaling the boxes back up can cut off the outer pixels
     * of a glyph; the measurement needs its edge and the ring around it.
     */
    private const SCALED_BOX_PADDING = 3;

    public function __construct(
        private readonly ImagePreprocessorInterface $imagePreprocessor,
        private readonly TextLocator $textLocator,
        private readonly TextLineMeasurer $measurer,
        private readonly TextContrastRating $rating,
        private readonly TextContrastRepository $repository,
        private readonly Context $context,
    ) {}

    public function analyze(File $file): TextContrastAnalysis
    {
        $measureImage = RgbImage::fromBinary($this->imagePreprocessor->prepare($file, self::MEASURE_MAX_EDGE)->data);
        $measureWidth = $measureImage->width();
        $measureHeight = $measureImage->height();

        // Measured at full size: downscaling blurs small, thin text, the snapped
        // colour misses the glyphs and ratings flip.
        [$sentWidth, $sentHeight] = VisionImageSize::fit($measureWidth, $measureHeight);
        $wasResized = $sentWidth !== $measureWidth || $sentHeight !== $measureHeight;
        $sentImage = $wasResized ? $measureImage->resizedTo($sentWidth, $sentHeight) : $measureImage;
        $payload = VisionPayload::fromImage($sentImage);

        $located = $this->textLocator->locate($payload);
        // The encoded payload and the downscaled copy are dead weight while
        // measuring, which needs the memory itself.
        unset($sentImage, $payload);

        $lines = [];
        foreach ($located->lines as $locatedLine) {
            $box = $locatedLine->box->scaledTo(
                $sentWidth,
                $sentHeight,
                $measureWidth,
                $measureHeight,
                $wasResized ? self::SCALED_BOX_PADDING : 0,
            );
            if ($box === null) {
                continue;
            }

            $color = $locatedLine->claimedColor;
            $measurement = null;
            $reason = null;
            if ($this->measurer->isOnTransparentBackground($measureImage, $box)) {
                $reason = UnmeasurableReason::TRANSPARENT;
            } elseif ($color === null) {
                $reason = UnmeasurableReason::NO_COLOR;
            } else {
                $color = $this->measurer->snapColor($measureImage, $box, $color);
                $measurement = $this->measurer->measure($measureImage, $box, $color);
                if ($measurement === null) {
                    $reason = UnmeasurableReason::NO_GLYPHS;
                }
            }

            $lines[] = new TextLine(
                $locatedLine->text,
                $box,
                $color,
                $locatedLine->isLogo,
                $measurement,
                $reason,
                $this->rating->forLine($measurement, $locatedLine->isLogo),
            );
        }

        $analysis = new TextContrastAnalysis(
            $file->getUid(),
            $file->getSha1(),
            $file->getModificationTime(),
            $this->rating->overall($lines),
            $located->provider,
            $located->model,
            (int)$this->context->getPropertyFromAspect('date', 'timestamp'),
            $measureWidth,
            $measureHeight,
            $lines,
        );
        $this->repository->save($analysis);

        return $analysis;
    }
}
