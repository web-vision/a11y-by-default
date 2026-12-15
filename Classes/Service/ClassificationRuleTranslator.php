<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Service;

use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * Resolves the label references of classification rules before they leave the backend, so the browser never
 * receives an untranslated LLL: key.
 */
final class ClassificationRuleTranslator
{
    /**
     * Fields other than the hints are passed on unchanged.
     *
     * @param array<string, array{responsibility: string, hint: string, developerHint?: string, ...}> $classificationRules
     * @return array<string, array{responsibility: string, hint: string, developerHint?: string, ...}>
     */
    public function translate(array $classificationRules, LanguageService $languageService): array
    {
        $translatedRules = [];
        foreach ($classificationRules as $ruleId => $rule) {
            $translatedRules[$ruleId] = $rule;
            $translatedRules[$ruleId]['hint'] = $languageService->sL($rule['hint']);
            if (isset($rule['developerHint'])) {
                $translatedRules[$ruleId]['developerHint'] = $languageService->sL($rule['developerHint']);
            }
        }

        return $translatedRules;
    }
}
