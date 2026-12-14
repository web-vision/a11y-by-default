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
        $altText = $this->normalize($subject->getEffectiveText('alternative'));
        $title = $this->normalize($subject->getEffectiveText('title'));

        if ($altText === '' || $title === '' || $altText !== $title) {
            return $this->ok($subject);
        }

        return $this->result($subject, CheckSeverity::WARNING, 'Alt text and title are identical.');
    }

    private function normalize(string $text): string
    {
        return mb_strtolower((string)preg_replace('/\s+/u', ' ', $text));
    }
}
