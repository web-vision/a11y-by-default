<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\AltText;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;

/**
 * Finds the images whose file metadata has no alternative text.
 */
final class MissingAltTextFinder
{
    /**
     * The file type of an image. The constant of the core moved between majors, `sys_file.type` keeps this value.
     */
    private const FILETYPE_IMAGE = 2;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
    ) {}

    /**
     * @param int $limit 0 means all
     */
    public function count(int $limit = 0): int
    {
        $total = (int)$this->buildQuery('COUNT(m.uid)')->executeQuery()->fetchOne();

        return $limit > 0 ? min($total, $limit) : $total;
    }

    /**
     * Streamed, not fetched into an array: the run spends most of its time waiting on an HTTP call, and a large
     * media library is a lot of rows to hold meanwhile.
     *
     * @param int $limit 0 means all
     * @return iterable<array<string, mixed>> rows with `uid`, `file` and `sys_language_uid`
     */
    public function rows(int $limit = 0): iterable
    {
        $query = $this->buildQuery('m.uid', 'm.file', 'm.sys_language_uid');
        if ($limit > 0) {
            $query->setMaxResults($limit);
        }

        return $query->executeQuery()->iterateAssociative();
    }

    /**
     * The row query and its count share one definition, so the progress bar never disagrees with what is processed.
     */
    private function buildQuery(string ...$select): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_metadata');
        // Live records only: the command runs in workspace 0, so a workspace version would be billed twice and
        // written into the draft.
        $queryBuilder->getRestrictions()->add(new WorkspaceRestriction(0));
        $queryBuilder->selectLiteral(...$select)
            ->from('sys_file_metadata', 'm')
            ->join('m', 'sys_file', 'f', $queryBuilder->expr()->eq('f.uid', $queryBuilder->quoteIdentifier('m.file')))
            ->where(
                $queryBuilder->expr()->eq('f.type', $queryBuilder->createNamedParameter(self::FILETYPE_IMAGE, Connection::PARAM_INT)),
                // A file gone from the storage cannot be read, and would fail again in every scheduled run.
                $queryBuilder->expr()->eq('f.missing', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->isNull('m.alternative'),
                    $queryBuilder->expr()->eq('m.alternative', $queryBuilder->createNamedParameter('')),
                ),
            );

        return $queryBuilder;
    }
}
