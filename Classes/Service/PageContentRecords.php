<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Service;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * The content elements the rendered page of one language shows. Use it for everything the browser scan compares
 * the rendered page with.
 *
 * These are the elements of that language and of "all languages", and where the site language falls back to the
 * default language, the default elements without a translation in it, each with its own uid and data. A hidden
 * translation counts as missing, as the frontend preview renders the default element in its place.
 */
final class PageContentRecords
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly SiteFinder $siteFinder,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function contentElementsOf(int $pageUid, int $language): array
    {
        $fallsBack = $this->fallsBackToDefaultLanguage($pageUid, $language);
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $result = $queryBuilder
            ->select('*')
            ->from('tt_content')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->in(
                    'sys_language_uid',
                    $queryBuilder->createNamedParameter($fallsBack ? [$language, -1, 0] : [$language, -1], Connection::PARAM_INT_ARRAY)
                )
            )
            // The translations come before the default elements they replace.
            ->orderBy('sys_language_uid', 'DESC')
            ->addOrderBy('sorting')
            ->executeQuery();

        $rows = [];
        $translatedDefaultUids = [];
        while ($row = $result->fetchAssociative()) {
            if ((int)$row['sys_language_uid'] === 0 && isset($translatedDefaultUids[(int)$row['uid']])) {
                continue;
            }
            if ($fallsBack && (int)$row['sys_language_uid'] === $language && (int)$row['l18n_parent'] > 0) {
                $translatedDefaultUids[(int)$row['l18n_parent']] = true;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private function fallsBackToDefaultLanguage(int $pageUid, int $language): bool
    {
        if ($language <= 0) {
            return false;
        }
        try {
            $site = $this->siteFinder->getSiteByPageId($pageUid);
        } catch (SiteNotFoundException) {
            return false;
        }

        return ($site->getAllLanguages()[$language] ?? null)?->getFallbackType() === 'fallback';
    }
}
