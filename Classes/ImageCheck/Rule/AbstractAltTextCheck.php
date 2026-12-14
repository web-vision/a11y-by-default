<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\Rule;

use FGTCLB\A11yByDefault\ImageCheck\CheckInterface;
use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\Exception\UnsupportedCheckSubjectException;
use FGTCLB\A11yByDefault\ImageCheck\Subject\CheckSubjectInterface;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileReferenceSubject;

/**
 * Shared guards of all alt text checks: only image references are checked, and a reference marked decorative is
 * always OK, because an empty alt text is the correct markup for it.
 */
abstract class AbstractAltTextCheck implements CheckInterface
{
    final public function getScope(): CheckScope
    {
        return CheckScope::REFERENCE;
    }

    public function isEnabled(): bool
    {
        return true;
    }

    final public function check(CheckSubjectInterface $subject): CheckResult
    {
        if (!$subject instanceof FileReferenceSubject) {
            throw new UnsupportedCheckSubjectException(
                sprintf('%s only checks file references, %s given.', static::class, $subject::class),
                1791800001,
            );
        }

        if (!str_starts_with($subject->getFile()->getMimeType(), 'image/') || $subject->isDecorative()) {
            return $this->ok($subject);
        }

        return $this->checkAltText($subject);
    }

    abstract protected function checkAltText(FileReferenceSubject $subject): CheckResult;

    protected function ok(FileReferenceSubject $subject): CheckResult
    {
        return $this->result($subject, CheckSeverity::OK, 'OK');
    }

    /**
     * @param array<string, mixed>|null $details
     */
    protected function result(
        FileReferenceSubject $subject,
        CheckSeverity $severity,
        string $message,
        ?array $details = null,
    ): CheckResult {
        return new CheckResult(
            $this->getIdentifier(),
            $subject->getFileUid(),
            $subject->getFileReferenceUid(),
            CheckScope::REFERENCE,
            $severity,
            $message,
            $details,
        );
    }
}
