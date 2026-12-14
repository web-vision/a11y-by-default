<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\Rule;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\FileName\FileNameConventionAnalyzer;
use FGTCLB\A11yByDefault\ImageCheck\CheckInterface;
use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\Subject\CheckSubjectInterface;

/**
 * The name of an image file says nothing about the image (`IMG_4711`, `2024-05-12`, `bild-1`). Only active when
 * the feature switch `features.fileNameCheck` is on.
 */
final class FileNameConventionCheck implements CheckInterface
{
    public function __construct(
        private readonly FileNameConventionAnalyzer $analyzer,
        private readonly FeatureToggles $featureToggles,
    ) {}

    public function getIdentifier(): string
    {
        return 'file-name-convention';
    }

    public function getScope(): CheckScope
    {
        return CheckScope::FILE;
    }

    public function isEnabled(): bool
    {
        return $this->featureToggles->fileNameCheckEnabled();
    }

    public function check(CheckSubjectInterface $subject): CheckResult
    {
        $file = $subject->getFile();
        $match = str_starts_with($file->getMimeType(), 'image/') ? $this->analyzer->match($file->getName()) : null;

        if ($match === null) {
            return $this->result($subject, CheckSeverity::OK, 'File name is descriptive.');
        }

        $details = ['pattern' => $match->pattern->value];
        if ($match->counter !== null) {
            $details['counter'] = $match->counter;
        }

        return $this->result($subject, CheckSeverity::WARNING, 'File name is not descriptive.', $details);
    }

    /**
     * @param array<string, mixed>|null $details
     */
    private function result(CheckSubjectInterface $subject, CheckSeverity $severity, string $message, ?array $details = null): CheckResult
    {
        return new CheckResult(
            $this->getIdentifier(),
            $subject->getFileUid(),
            $subject->getFileReferenceUid(),
            CheckScope::FILE,
            $severity,
            $message,
            $details,
        );
    }
}
