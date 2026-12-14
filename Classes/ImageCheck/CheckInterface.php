<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck;

use FGTCLB\A11yByDefault\ImageCheck\Subject\CheckSubjectInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One rule of the image data checks. Implement it in any extension and the rule joins the checks: the interface
 * is autoconfigured with the tag {@see self::TAG}, which the {@see CheckRegistry} collects.
 */
#[AutoconfigureTag(self::TAG)]
interface CheckInterface
{
    public const TAG = 'a11y_by_default.image_check';

    /**
     * Stable identifier of the rule, also the suffix of the label keys `finding.<identifier>` and
     * `issue.help.<identifier>`.
     */
    public function getIdentifier(): string;

    public function getScope(): CheckScope;

    /**
     * Whether the rule takes part in the checks. A rule behind a feature switch returns the effective state of
     * that switch; the registry never hands out a disabled rule.
     */
    public function isEnabled(): bool;

    public function check(CheckSubjectInterface $subject): CheckResult;
}
