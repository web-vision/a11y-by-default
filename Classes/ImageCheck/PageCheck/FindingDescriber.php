<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckLabelResolver;
use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\Rule\TextContrastCheck;
use FGTCLB\A11yByDefault\TextContrast\TextContrastLabels;
use FGTCLB\A11yByDefault\TextContrast\View\RatioFormatter;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * Editor-facing text for a check result. `CheckResult::$message` stays a fixed English string for logs; every
 * surface describes findings through here, so none words the same issue differently.
 */
#[Autoconfigure(public: true)]
final class FindingDescriber
{
    public function __construct(
        private readonly CheckLabelResolver $labelResolver,
    ) {}

    public function describe(CheckResult $result, LanguageService $languageService): string
    {
        if ($result->checkIdentifier === 'suspicious-alt-text') {
            return $this->describeSuspiciousAltText($result, $languageService);
        }

        if ($result->checkIdentifier === TextContrastCheck::IDENTIFIER) {
            return $this->describeTextContrast($result, $languageService);
        }

        $message = $this->label($languageService, $result, 'finding.' . $result->checkIdentifier);

        return $message !== ''
            ? $message
            : sprintf($this->label($languageService, $result, 'finding.unknown'), $result->checkIdentifier);
    }

    private function describeSuspiciousAltText(CheckResult $result, LanguageService $languageService): string
    {
        $reasons = [];
        foreach ($result->details['patterns'] ?? [] as $pattern) {
            $reason = $this->label($languageService, $result, 'finding.suspicious-alt-text.' . $pattern);
            $reasons[] = $pattern === 'redundant-prefix'
                ? sprintf($reason, (string)($result->details['prefix'] ?? ''))
                : $reason;
        }

        return sprintf($this->label($languageService, $result, 'finding.suspicious-alt-text'), implode(', ', array_filter($reasons)));
    }

    private function describeTextContrast(CheckResult $result, LanguageService $languageService): string
    {
        $worst = $result->details['worst'] ?? null;
        if (!is_float($worst) && !is_int($worst)) {
            return $languageService->sL(TextContrastLabels::FILE . 'finding.text-contrast.unmeasurable');
        }

        $key = $result->severity === CheckSeverity::INFO ? 'finding.text-contrast.info' : 'finding.text-contrast.warning';

        return sprintf(
            $languageService->sL(TextContrastLabels::FILE . $key),
            (int)($result->details['count'] ?? 0),
            RatioFormatter::format((float)$worst, $languageService->sL(TextContrastLabels::FILE . 'format.decimalSeparator')),
        );
    }

    private function label(LanguageService $languageService, CheckResult $result, string $key): string
    {
        return $this->labelResolver->label($languageService, $result->checkIdentifier, $key);
    }
}
