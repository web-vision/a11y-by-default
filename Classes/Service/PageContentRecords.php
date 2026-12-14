<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Service;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Versioning\VersionState;

/**
 * The content elements the rendered page of one language shows and their file references, in the workspace of the
 * context. Use it for everything the browser scan compares the rendered page with.
 *
 * These are the elements of that language and of "all languages", and where the site language falls back to the
 * default language, the default elements without a translation in it, each with its own uid and data. A hidden
 * translation counts as missing, as the frontend preview renders the default element in its place.
 *
 * In a workspace a record is the workspace version under the uid of the live record, as the frontend renders it.
 * Records new in the workspace are included, records deleted in the workspace or moved to another page are not.
 * Hidden and scheduled records are left out, judged by the version.
 */
final class PageContentRecords
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly Context $context,
        private readonly SiteFinder $siteFinder,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function contentElementsOf(int $pageUid, int $language): array
    {
        $fallsBack = $this->fallsBackToDefaultLanguage($pageUid, $language);
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $queryBuilder
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->in(
                    'sys_language_uid',
                    $queryBuilder->createNamedParameter($fallsBack ? [$language, -1, 0] : [$language, -1], Connection::PARAM_INT_ARRAY)
                )
            )
            // The translations come before the default elements they replace.
            ->orderBy('sys_language_uid', 'DESC')
            ->addOrderBy('sorting');

        $rows = [];
        $translatedDefaultUids = [];
        foreach ($this->fetchOverlaid('tt_content', $queryBuilder) as $row) {
            // A record moved to this page in the workspace carries the new pid in its version.
            if ((int)$row['pid'] !== $pageUid
                || ((int)$row['sys_language_uid'] === 0 && isset($translatedDefaultUids[(int)$row['uid']]))
            ) {
                continue;
            }
            if ($fallsBack && (int)$row['sys_language_uid'] === $language && (int)$row['l18n_parent'] > 0) {
                $translatedDefaultUids[(int)$row['l18n_parent']] = true;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * The references point to the live uid of the content element in every workspace.
     *
     * @param list<int> $contentUids live uids
     * @return list<array<string, mixed>>
     */
    public function fileReferencesOf(array $contentUids): array
    {
        if ($contentUids === []) {
            return [];
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_reference');
        $queryBuilder
            ->where(
                $queryBuilder->expr()->eq('tablenames', $queryBuilder->createNamedParameter('tt_content')),
                $queryBuilder->expr()->in(
                    'uid_foreign',
                    $queryBuilder->createNamedParameter($contentUids, Connection::PARAM_INT_ARRAY)
                )
            )
            ->orderBy('uid_foreign')
            ->addOrderBy('sorting_foreign');

        return $this->fetchOverlaid('sys_file_reference', $queryBuilder);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchOverlaid(string $table, QueryBuilder $queryBuilder): array
    {
        $workspaceId = (int)$this->context->getPropertyFromAspect('workspace', 'id', 0);
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new WorkspaceRestriction($workspaceId));
        $queryBuilder->select('*')->from($table);

        $rows = [];
        $result = $queryBuilder->executeQuery();
        while ($row = $result->fetchAssociative()) {
            BackendUtility::workspaceOL($table, $row, $workspaceId, true);
            if (!is_array($row)
                || (int)($row['t3ver_state'] ?? 0) === VersionState::DELETE_PLACEHOLDER->value
                || !$this->isVisible($table, $row)
            ) {
                continue;
            }
            $row['uid'] = $this->liveUidOf($row);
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

    /**
     * The uid of the live record: a version moved in the workspace keeps its own uid in the overlay.
     *
     * @param array<string, mixed> $row
     */
    private function liveUidOf(array $row): int
    {
        if ((int)($row['t3ver_state'] ?? 0) === VersionState::MOVE_POINTER->value && (int)($row['t3ver_oid'] ?? 0) > 0) {
            return (int)$row['t3ver_oid'];
        }

        return (int)$row['uid'];
    }

    /**
     * What the default restrictions of a query check, applied to the version rather than to the live record.
     *
     * @param array<string, mixed> $row
     */
    private function isVisible(string $table, array $row): bool
    {
        $enableColumns = $GLOBALS['TCA'][$table]['ctrl']['enablecolumns'] ?? [];
        $accessTime = (int)$this->context->getPropertyFromAspect('date', 'accessTime', 0);

        if (isset($enableColumns['disabled']) && (int)($row[$enableColumns['disabled']] ?? 0) === 1) {
            return false;
        }
        if (isset($enableColumns['starttime']) && (int)($row[$enableColumns['starttime']] ?? 0) > $accessTime) {
            return false;
        }
        $endTime = isset($enableColumns['endtime']) ? (int)($row[$enableColumns['endtime']] ?? 0) : 0;

        return $endTime === 0 || $endTime > $accessTime;
    }
}
