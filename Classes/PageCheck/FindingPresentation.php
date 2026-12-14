<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\PageCheck;

use FGTCLB\A11yByDefault\Exception\InvalidFindingSeverityException;

/**
 * Impact, label, icon and badge of a finding, the PHP counterpart of `Severity.ts`. Use it wherever PHP renders a
 * finding, never a class name of your own.
 *
 * Other places that carry severity colours: `Severity.ts` and the severity filter buttons in
 * `Resources/Private/Templates/A11y/Index.html`, which hard-code the button classes and must follow this mapping.
 */
final class FindingPresentation
{
    public const CALLOUT_FINDINGS = 'warning';
    public const CALLOUT_NONE = 'success';

    /**
     * Worst first.
     */
    private const PRESENTATION = [
        // Red, orange, yellow, grey. The core has no orange: "serious" is a variant of the extension,
        // see Resources/Public/Css/severity.css.
        'critical' => [
            'labelKey' => 'module.filters.severity.critical',
            'icon' => 'status-dialog-error',
            'badge' => 'text-bg-danger',
        ],
        'serious' => [
            'labelKey' => 'module.filters.severity.serious',
            'icon' => 'status-dialog-warning',
            'badge' => 'a11y-severity-serious',
        ],
        'moderate' => [
            'labelKey' => 'module.filters.severity.moderate',
            'icon' => 'status-dialog-information',
            'badge' => 'text-bg-warning',
        ],
        'minor' => [
            'labelKey' => 'module.filters.severity.minor',
            'icon' => 'status-dialog-notification',
            'badge' => 'text-bg-secondary',
        ],
    ];

    /**
     * The impact of a check severity (`error`, `warning`, `info`).
     */
    private const CHECK_SEVERITY_IMPACT = [
        'error' => 'serious',
        'warning' => 'moderate',
        'info' => 'minor',
    ];

    /**
     * @return array{impact: string, labelKey: string, icon: string, badge: string}
     */
    public static function forImpact(string $impact): array
    {
        if (!isset(self::PRESENTATION[$impact])) {
            throw new InvalidFindingSeverityException(
                sprintf('Unknown impact "%s".', $impact),
                1797251708,
            );
        }

        return ['impact' => $impact] + self::PRESENTATION[$impact];
    }

    /**
     * @param string $severity `error`, `warning` or `info`
     * @return array{impact: string, labelKey: string, icon: string, badge: string}
     */
    public static function forCheckSeverity(string $severity): array
    {
        if (!isset(self::CHECK_SEVERITY_IMPACT[$severity])) {
            throw new InvalidFindingSeverityException(
                sprintf('Unknown check severity "%s".', $severity),
                1797251713,
            );
        }

        return self::forImpact(self::CHECK_SEVERITY_IMPACT[$severity]);
    }

    /**
     * @return list<string> impact levels, worst first
     */
    public static function impacts(): array
    {
        return array_keys(self::PRESENTATION);
    }

    /**
     * The frame does not follow the worst finding: any finding is a warning, none is a success.
     */
    public static function callout(bool $hasFindings): string
    {
        return $hasFindings ? self::CALLOUT_FINDINGS : self::CALLOUT_NONE;
    }
}
