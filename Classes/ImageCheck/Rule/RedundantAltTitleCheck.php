<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\Rule;

use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileReferenceSubject;

/**
 * Screen readers announce alt and title one after the other; an identical title adds nothing but repetition.
 */
final class RedundantAltTitleCheck extends AbstractAltTextCheck
{
    public function getIdentifier(): string
    {
        return 'redundant-alt-title';
    }

    protected function checkAltText(FileReferenceSubject $subject): CheckResult
    {
        $altText = $subject->getEffectiveText('alternative');
        $title = $subject->getEffectiveText('title');

        if ($altText === '' || $title === '' || mb_strtolower($altText) !== mb_strtolower($title)) {
            return $this->ok($subject);
        }

        return $this->result($subject, CheckSeverity::WARNING, 'Alt text and title are identical.');
    }
}
