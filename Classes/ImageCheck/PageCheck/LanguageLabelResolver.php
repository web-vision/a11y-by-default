<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\ImageCheck\ImageCheckLabels;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

final class LanguageLabelResolver
{
    public function label(int $languageUid, ?Site $site, LanguageService $languageService): string
    {
        if ($languageUid === -1) {
            return $languageService->sL(ImageCheckLabels::FILE . 'panel.allLanguages');
        }

        $language = $this->language($languageUid, $site);

        return $language !== null
            ? $language->getTitle()
            : sprintf($languageService->sL(ImageCheckLabels::FILE . 'panel.language.unknown'), $languageUid);
    }

    public function flag(int $languageUid, ?Site $site): string
    {
        return $languageUid === -1 ? '' : ($this->language($languageUid, $site)?->getFlagIdentifier() ?? '');
    }

    private function language(int $languageUid, ?Site $site): ?SiteLanguage
    {
        try {
            return $site?->getLanguageById($languageUid);
        } catch (\InvalidArgumentException) {
            // language removed from the site config: callers fall back to the uid label
            return null;
        }
    }
}
