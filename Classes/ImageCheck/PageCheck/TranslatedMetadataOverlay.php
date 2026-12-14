<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Versioning\VersionState;

/**
 * Gives a file reference of a translated record the file metadata of its language. Every place judging a reference
 * (the page report, the findings box, the hints and badges of a reference) has to apply it, otherwise they judge the
 * same image against different texts.
 *
 * In the backend FileReference::getProperty() falls back to the metadata of the default language only, while the
 * frontend overlays the metadata to the page language (FileMetadataOverlayAspect). A translated reference with a NULL
 * alt text or title would otherwise be judged against what it does not show. Without a metadata translation the
 * frontend shows the default language too, so the reference is kept as it is.
 */
#[Autoconfigure(public: true)]
final class TranslatedMetadataOverlay
{
    /** Reference fields that fall back to sys_file_metadata when NULL and that the checks read. */
    private const METADATA_FALLBACK_FIELDS = ['alternative', 'title'];

    public function __construct(
        private readonly ConnectionPool $connectionPool,
    ) {}

    public function apply(FileReference $fileReference, int $languageUid, int $workspaceId): FileReference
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

        $translation = $this->translationOf($fileReference->getOriginalFile()->getUid(), $languageUid, $workspaceId);
        if ($translation === null) {
            return $fileReference;
        }

        foreach ($nullFields as $field) {
            $referenceProperties[$field] = $translation[$field] ?? null;
        }

        return new FileReference($referenceProperties);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function translationOf(int $fileUid, int $languageUid, int $workspaceId): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_metadata');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new WorkspaceRestriction($workspaceId));
        $result = $queryBuilder->select('*')
            ->from('sys_file_metadata')
            ->where(
                $queryBuilder->expr()->eq('file', $queryBuilder->createNamedParameter($fileUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageUid, Connection::PARAM_INT)),
            )
            ->executeQuery();
        while ($row = $result->fetchAssociative()) {
            BackendUtility::workspaceOL('sys_file_metadata', $row, $workspaceId, true);
            if (is_array($row) && (int)($row['t3ver_state'] ?? 0) !== VersionState::DELETE_PLACEHOLDER->value) {
                return $row;
            }
        }

        return null;
    }
}
