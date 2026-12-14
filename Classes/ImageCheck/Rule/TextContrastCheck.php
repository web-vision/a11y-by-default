<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\Rule;

use FGTCLB\A11yByDefault\ImageCheck\CheckInterface;
use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\Subject\CheckSubjectInterface;
use FGTCLB\A11yByDefault\TextContrast\TextContrastAccess;
use FGTCLB\A11yByDefault\TextContrast\TextContrastRepository;

/**
 * Only reads the stored analysis: FILE checks run on every panel and form
 * load, so this one must never trigger a (paid) analysis itself.
 */
final class TextContrastCheck implements CheckInterface
{
    public const IDENTIFIER = 'text-contrast';

    public function __construct(
        private readonly TextContrastRepository $repository,
        private readonly TextContrastAccess $access,
    ) {}

    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    public function getScope(): CheckScope
    {
        return CheckScope::FILE;
    }

    public function isEnabled(): bool
    {
        return $this->access->isEnabled();
    }

    public function check(CheckSubjectInterface $subject): CheckResult
    {
        $file = $subject->getFile();

        if (!$this->access->isEnabled() || !$this->access->isAnalyzable($file)) {
            return $this->okResult($subject);
        }

        $analysis = $this->repository->findByFileUid($subject->getFileUid());
        if ($analysis === null || !$analysis->isCurrentFor($file) || $analysis->severity === CheckSeverity::OK) {
            return $this->okResult($subject);
        }

        $worst = $analysis->weakestRatio();

        return new CheckResult(
            self::IDENTIFIER,
            $subject->getFileUid(),
            $subject->getFileReferenceUid(),
            CheckScope::FILE,
            $analysis->severity,
            match (true) {
                $analysis->severity === CheckSeverity::WARNING => 'Text in the image has insufficient contrast.',
                $worst === null => 'Text in the image could not be measured.',
                default => 'Text in the image may only be readable when displayed large.',
            },
            [
                'count' => $analysis->countAtOverallLevel(),
                'worst' => $worst !== null ? round($worst, 4) : null,
            ],
        );
    }

    private function okResult(CheckSubjectInterface $subject): CheckResult
    {
        return new CheckResult(
            self::IDENTIFIER,
            $subject->getFileUid(),
            $subject->getFileReferenceUid(),
            CheckScope::FILE,
            CheckSeverity::OK,
            'No text contrast issue known.',
        );
    }
}
