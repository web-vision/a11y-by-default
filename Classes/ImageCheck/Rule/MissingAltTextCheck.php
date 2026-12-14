<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\Rule;

use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileReferenceSubject;

final class MissingAltTextCheck extends AbstractAltTextCheck
{
    public function getIdentifier(): string
    {
        return 'missing-alt-text';
    }

    protected function checkAltText(FileReferenceSubject $subject): CheckResult
    {
        if ($subject->getEffectiveText('alternative') !== '') {
            return $this->ok($subject);
        }

        return $this->result($subject, CheckSeverity::ERROR, 'Alt text is missing.');
    }
}
