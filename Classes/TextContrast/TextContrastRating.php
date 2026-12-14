<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast;

use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\TextContrast\Measurement\LineMeasurement;

/**
 * Two levels because the check cannot know whether text is displayed large
 * (WCAG 3:1) or normal (4.5:1). Never ERROR: the measurement is an estimate.
 */
final class TextContrastRating
{
    public const WARNING_BELOW = 3.0;
    public const INFO_BELOW = 4.5;

    public function forLine(?LineMeasurement $measurement, bool $isLogo): CheckSeverity
    {
        if ($isLogo) {
            return CheckSeverity::OK;
        }
        if ($measurement === null) {
            return CheckSeverity::INFO;
        }

        return match (true) {
            $measurement->worst < self::WARNING_BELOW => CheckSeverity::WARNING,
            $measurement->worst < self::INFO_BELOW => CheckSeverity::INFO,
            default => CheckSeverity::OK,
        };
    }

    /**
     * @param list<TextLine> $lines
     */
    public function overall(array $lines): CheckSeverity
    {
        $overall = CheckSeverity::OK;
        foreach ($lines as $line) {
            if ($line->severity->weight() > $overall->weight()) {
                $overall = $line->severity;
            }
        }

        return $overall;
    }
}
