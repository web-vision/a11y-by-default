<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck;

use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * The language of a record on a page, as the ISO 639-1 code the word lists of the alt text check are keyed by.
 */
final class PageLanguageResolver
{
    public function __construct(
        private readonly SiteFinder $siteFinder,
    ) {}

    /**
     * @param int $languageUid `sys_language_uid` of the record; -1 (all languages) counts as the default language
     * @return string|null null when the page has no site or the site no such language
     */
    public function isoCode(int $languageUid, int $pageId): ?string
    {
        try {
            $site = $this->siteFinder->getSiteByPageId($pageId);
            $languageId = $languageUid === -1 ? $site->getDefaultLanguage()->getLanguageId() : $languageUid;
            $code = $site->getLanguageById($languageId)->getLocale()->getLanguageCode();
        } catch (SiteNotFoundException|\InvalidArgumentException) {
            return null;
        }

        return $code !== '' ? $code : null;
    }
}
