<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckLabelResolver;
use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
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

    private function label(LanguageService $languageService, CheckResult $result, string $key): string
    {
        return $this->labelResolver->label($languageService, $result->checkIdentifier, $key);
    }
}
