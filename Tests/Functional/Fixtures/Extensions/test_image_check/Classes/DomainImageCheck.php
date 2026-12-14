<?php

declare(strict_types=1);

namespace FGTCLB\TestImageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckInterface;
use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\LabelReferenceProviderInterface;
use FGTCLB\A11yByDefault\ImageCheck\Subject\CheckSubjectInterface;

final class DomainImageCheck implements CheckInterface, LabelReferenceProviderInterface
{
    public const IDENTIFIER = 'domain-image';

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
        return true;
    }

    public function getLabelReferencePrefix(): string
    {
        return 'test_image_check.domain:';
    }

    public function check(CheckSubjectInterface $subject): CheckResult
    {
        return new CheckResult(
            self::IDENTIFIER,
            $subject->getFileUid(),
            $subject->getFileReferenceUid(),
            CheckScope::FILE,
            CheckSeverity::WARNING,
            'Domain check.',
        );
    }
}
