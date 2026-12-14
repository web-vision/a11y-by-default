<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Expression\CompositeExpression;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\FileRepository;
use TYPO3\CMS\Core\Versioning\VersionState;

/**
 * Collects the image references of one page: tt_content in all languages plus one
 * level of inline child records (Bootstrap Package carousel/card items and alike),
 * hidden and scheduled records included, in the given workspace.
 *
 * References are resolved through `FileRepository::findByRelation()`: it uses the RelationHandler with the
 * workspace id and processes delete placeholders, which a hand-written `sys_file_reference` query would have to
 * rebuild.
 */
#[Autoconfigure(public: true)]
final class PageImageReferenceCollector
{
    /** Reference fields that fall back to sys_file_metadata when NULL and that the checks read. */
    private const METADATA_FALLBACK_FIELDS = ['alternative', 'title'];

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly FileRepository $fileRepository,
        private readonly Context $context,
    ) {}

    /**
     * @return list<CollectedReference>
     */
    public function collect(int $pageId, int $workspaceId): array
    {
        $contentRows = array_values(array_filter(
            $this->fetchRows(
                'tt_content',
                $workspaceId,
                static fn(QueryBuilder $queryBuilder): string => (string)$queryBuilder->expr()->eq(
                    'pid',
                    $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)
                ),
                ['colPos', 'sorting'],
            ),
            // Defensive guard only: workspaceOL(..., true) already drops live rows
            // moved away in the workspace, and move pointers carry the new pid.
            static fn(array $row): bool => (int)$row['pid'] === $pageId,
        ));
        if ($contentRows === []) {
            return [];
        }

        $childrenByParent = $this->fetchChildRows(array_map($this->liveUidOf(...), $contentRows), $workspaceId);

        $references = [];
        foreach ($contentRows as $contentRow) {
            // Inline children point to the live parent uid, which differs from the
            // row uid for a content element moved in the workspace (move pointer).
            $contentUid = $this->liveUidOf($contentRow);
            $title = BackendUtility::getRecordTitle('tt_content', $contentRow);
            $type = (string)BackendUtility::getProcessedValue('tt_content', 'CType', (string)($contentRow['CType'] ?? ''));
            $languageUid = (int)($contentRow['sys_language_uid'] ?? 0);
            $contentHidden = $this->isHidden('tt_content', $contentRow);

            foreach ($this->imageReferencesOf('tt_content', $contentRow, $workspaceId) as $fileReference) {
                $fileReference = $this->withTranslatedMetadata($fileReference, $languageUid, $workspaceId);
                $references[] = new CollectedReference(
                    $fileReference,
                    $contentUid,
                    $title,
                    $type,
                    $languageUid,
                    $contentHidden || $this->isReferenceHidden($fileReference),
                    'tt_content',
                    $contentUid,
                );
            }

            foreach ($childrenByParent[$contentUid] ?? [] as ['table' => $childTable, 'row' => $childRow]) {
                $childHidden = $contentHidden || $this->isHidden($childTable, $childRow);
                foreach ($this->imageReferencesOf($childTable, $childRow, $workspaceId) as $fileReference) {
                    $fileReference = $this->withTranslatedMetadata($fileReference, $languageUid, $workspaceId);
                    $references[] = new CollectedReference(
                        $fileReference,
                        $contentUid,
                        $title,
                        $type,
                        $languageUid,
                        $childHidden || $this->isReferenceHidden($fileReference),
                        $childTable,
                        $this->liveUidOf($childRow),
                        BackendUtility::getRecordTitle($childTable, $childRow),
                    );
                }
            }
        }

        return $references;
    }

    /**
     * One query per inline child table, never per content element.
     *
     * @param list<int> $contentUids
     * @return array<int, list<array{table: string, row: array<string, mixed>}>> keyed by parent tt_content uid
     */
    private function fetchChildRows(array $contentUids, int $workspaceId): array
    {
        $childrenByParent = [];
        foreach ($this->inlineChildRelationsOf('tt_content') as $relation) {
            $table = $relation['table'];
            $foreignField = $relation['foreignField'];
            $foreignTableField = $relation['foreignTableField'];
            $sortBy = $GLOBALS['TCA'][$table]['ctrl']['sortby'] ?? null;

            $rows = $this->fetchRows(
                $table,
                $workspaceId,
                static function (QueryBuilder $queryBuilder) use ($contentUids, $foreignField, $foreignTableField): CompositeExpression {
                    $constraints = [
                        $queryBuilder->expr()->in(
                            $foreignField,
                            $queryBuilder->createNamedParameter($contentUids, Connection::PARAM_INT_ARRAY)
                        ),
                    ];
                    if ($foreignTableField !== null) {
                        $constraints[] = $queryBuilder->expr()->eq(
                            $foreignTableField,
                            $queryBuilder->createNamedParameter('tt_content')
                        );
                    }

                    return $queryBuilder->expr()->and(...$constraints);
                },
                is_string($sortBy) ? [$sortBy] : [],
            );

            foreach ($rows as $row) {
                $childrenByParent[(int)$row[$foreignField]][] = ['table' => $table, 'row' => $row];
            }
        }

        return $childrenByParent;
    }

    /**
     * @param \Closure(QueryBuilder): (string|CompositeExpression) $constraint
     * @param list<string> $orderBy
     * @return list<array<string, mixed>>
     */
    private function fetchRows(string $table, int $workspaceId, \Closure $constraint, array $orderBy): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        // Hidden and scheduled records are checked on purpose: they usually go live later.
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new WorkspaceRestriction($workspaceId));
        $queryBuilder->select('*')->from($table)->where($constraint($queryBuilder));
        foreach ($orderBy as $field) {
            $queryBuilder->addOrderBy($field);
        }

        $rows = [];
        $result = $queryBuilder->executeQuery();
        while ($row = $result->fetchAssociative()) {
            BackendUtility::workspaceOL($table, $row, $workspaceId, true);
            if (!is_array($row) || (int)($row['t3ver_state'] ?? 0) === VersionState::DELETE_PLACEHOLDER->value) {
                continue;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $row
     * @return list<FileReference>
     */
    private function imageReferencesOf(string $table, array $row, int $workspaceId): array
    {
        $references = [];
        foreach ($this->fileFieldsOf($table) as $field) {
            // The field holds the reference count; skipping empty fields keeps the
            // number of queries proportional to records that actually have images.
            if ((int)($row[$field] ?? 0) === 0) {
                continue;
            }
            foreach ($this->fileRepository->findByRelation($table, $field, (int)$row['uid'], $workspaceId) as $fileReference) {
                $file = $fileReference->getOriginalFile();
                if (!$file->isMissing() && str_starts_with($file->getMimeType(), 'image/')) {
                    $references[] = $fileReference;
                }
            }
        }

        return $references;
    }

    /**
     * In the backend FileReference::getProperty() falls back to the metadata of the
     * default language only, while the frontend overlays the metadata to the page
     * language (FileMetadataOverlayAspect). A translated reference with a NULL alt
     * text or title would otherwise be judged against what it does not show.
     * Without a metadata translation the frontend shows the default language too,
     * so the reference is kept as it is.
     */
    private function withTranslatedMetadata(FileReference $fileReference, int $languageUid, int $workspaceId): FileReference
    {
        if ($languageUid <= 0) {
            return $fileReference;
        }
        $referenceProperties = $fileReference->getReferenceProperties();
        $nullFields = array_filter(
            self::METADATA_FALLBACK_FIELDS,
            static fn(string $field): bool => array_key_exists($field, $referenceProperties) && $referenceProperties[$field] === null
        );
        if ($nullFields === []) {
            return $fileReference;
        }

        $fileUid = $fileReference->getOriginalFile()->getUid();
        $translation = $this->fetchRows(
            'sys_file_metadata',
            $workspaceId,
            static fn(QueryBuilder $queryBuilder): CompositeExpression => $queryBuilder->expr()->and(
                $queryBuilder->expr()->eq('file', $queryBuilder->createNamedParameter($fileUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageUid, Connection::PARAM_INT)),
            ),
            [],
        )[0] ?? null;
        if ($translation === null) {
            return $fileReference;
        }

        foreach ($nullFields as $field) {
            $referenceProperties[$field] = $translation[$field] ?? null;
        }

        return new FileReference($referenceProperties);
    }

    /**
     * @return list<string>
     */
    private function fileFieldsOf(string $table): array
    {
        $fields = [];
        foreach ($GLOBALS['TCA'][$table]['columns'] ?? [] as $field => $column) {
            if (($column['config']['type'] ?? '') === 'file') {
                $fields[] = (string)$field;
            }
        }

        return $fields;
    }

    /**
     * Inline relations of $table to other records, deduplicated by table and pointer
     * field. Skipped: sys_file_reference (TCA type "file" covers it), tt_content
     * (nested content elements are on the same page and found by the pid query
     * already) and child tables without a file field (nothing to collect there).
     *
     * @return list<array{table: string, foreignField: string, foreignTableField: string|null}>
     */
    private function inlineChildRelationsOf(string $table): array
    {
        $relations = [];
        foreach ($GLOBALS['TCA'][$table]['columns'] ?? [] as $column) {
            $config = $column['config'] ?? [];
            $foreignTable = $config['foreign_table'] ?? '';
            $foreignField = $config['foreign_field'] ?? '';
            if (($config['type'] ?? '') !== 'inline'
                || $foreignTable === '' || $foreignTable === 'sys_file_reference' || $foreignTable === 'tt_content'
                || $foreignField === '' || !isset($GLOBALS['TCA'][$foreignTable])
                || $this->fileFieldsOf($foreignTable) === []
            ) {
                continue;
            }
            $relations[$foreignTable . ':' . $foreignField] = [
                'table' => $foreignTable,
                'foreignField' => $foreignField,
                'foreignTableField' => ($config['foreign_table_field'] ?? '') !== '' ? $config['foreign_table_field'] : null,
            ];
        }

        return array_values($relations);
    }

    /**
     * The uid of the live record: a move pointer is a workspace version with its
     * own uid, the live record is in t3ver_oid.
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
     * @param array<string, mixed> $row
     */
    private function isHidden(string $table, array $row): bool
    {
        $enableColumns = $GLOBALS['TCA'][$table]['ctrl']['enablecolumns'] ?? [];
        $now = (int)$this->context->getPropertyFromAspect('date', 'timestamp');

        if (isset($enableColumns['disabled']) && (int)($row[$enableColumns['disabled']] ?? 0) === 1) {
            return true;
        }
        if (isset($enableColumns['starttime']) && (int)($row[$enableColumns['starttime']] ?? 0) > $now) {
            return true;
        }
        $endTime = isset($enableColumns['endtime']) ? (int)($row[$enableColumns['endtime']] ?? 0) : 0;

        return $endTime > 0 && $endTime <= $now;
    }

    private function isReferenceHidden(FileReference $fileReference): bool
    {
        return (int)($fileReference->getReferenceProperties()['hidden'] ?? 0) === 1;
    }
}
