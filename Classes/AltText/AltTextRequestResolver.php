<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\AltText;

use FGTCLB\A11yByDefault\Exception\AltTextRequestRejectedException;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Turns the parameters of an alt text request into the image to describe, and refuses the request when the backend
 * user may not have it generated.
 *
 * Being logged in is not enough: without these checks any editor could have alt text generated for any record,
 * including records from page trees they cannot reach, which sends the image to an external service and bills the
 * installation for it.
 */
final class AltTextRequestResolver
{
    private const ALLOWED_TABLES = ['sys_file_reference', 'sys_file_metadata'];

    /**
     * The file type of an image. The constant of the core moved between majors, `getType()` keeps this value.
     */
    private const FILETYPE_IMAGE = 2;

    public function __construct(
        private readonly ResourceFactory $resourceFactory,
        private readonly ConnectionPool $connectionPool,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @param array<string, mixed> $queryParams
     * @throws AltTextRequestRejectedException
     */
    public function resolve(array $queryParams, BackendUserAuthentication $backendUser): ResolvedAltTextRequest
    {
        $recordUid = (int)($queryParams['recordUid'] ?? 0);
        $table = (string)($queryParams['recordTable'] ?? '');

        if (!in_array($table, self::ALLOWED_TABLES, true)) {
            throw new AltTextRequestRejectedException('invalidRequest', 400, 1797253399);
        }

        $column = $table === 'sys_file_reference' ? 'uid_local' : 'file';
        if ($recordUid > 0) {
            $row = $this->fetchRow($table, $column, $recordUid);
        } elseif ($table === 'sys_file_reference' && (int)($queryParams['pid'] ?? 0) > 0 && (int)($queryParams['fileUid'] ?? 0) > 0) {
            // A new reference has no uid yet but cannot be saved without its alt text, so the wizard sends what the
            // record will consist of. The values come from the client, which is why the page is mandatory: page 0
            // would skip the page permission check.
            $row = [
                $column => (int)$queryParams['fileUid'],
                'pid' => (int)$queryParams['pid'],
                'sys_language_uid' => (int)($queryParams['languageUid'] ?? 0),
            ];
        } else {
            throw new AltTextRequestRejectedException('invalidRequest', 400, 1797253400);
        }

        $fileUid = $row === null ? 0 : (int)$row[$column];
        if ($row === null || $fileUid <= 0) {
            throw new AltTextRequestRejectedException('notFound', 404, 1797253401);
        }

        if (!$this->mayEditRecord($backendUser, $table, $row)) {
            throw new AltTextRequestRejectedException('accessDenied', 403, 1797253402);
        }

        $file = $this->loadFile($fileUid);
        if (!$file->getStorage()->checkFileActionPermission('read', $file)) {
            throw new AltTextRequestRejectedException('accessDenied', 403, 1797253403);
        }
        if ($recordUid <= 0 && !$this->isWithinFileMounts($backendUser, $file)) {
            throw new AltTextRequestRejectedException('accessDenied', 403, 1797253404);
        }
        if ($file->getType() !== self::FILETYPE_IMAGE) {
            throw new AltTextRequestRejectedException('notAnImage', 400, 1797253405);
        }

        return new ResolvedAltTextRequest($file, $table, $recordUid, (int)$row['sys_language_uid'], (int)$row['pid']);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchRow(string $table, string $column, int $recordUid): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        // Editors maintain alt text on hidden records too, so only deleted rows stay out of reach.
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $row = $queryBuilder->select($column, 'pid', 'sys_language_uid')
            ->from($table)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($recordUid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();

        return $row === false ? null : $row;
    }

    /**
     * @throws AltTextRequestRejectedException
     */
    private function loadFile(int $fileUid): File
    {
        try {
            return $this->resourceFactory->getFileObject($fileUid);
        } catch (\Exception $exception) {
            $this->logger->warning('Alt text generation could not resolve the file.', [
                'fileUid' => $fileUid,
                'exception' => $exception,
            ]);

            throw new AltTextRequestRejectedException('notFound', 404, 1797253406);
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function mayEditRecord(BackendUserAuthentication $backendUser, string $table, array $row): bool
    {
        if ($backendUser->isAdmin()) {
            return true;
        }

        if (!$backendUser->check('tables_modify', $table) || !$backendUser->checkLanguageAccess((int)$row['sys_language_uid'])) {
            return false;
        }

        // `sys_file_metadata` has no page context; for it the file mount check is the boundary that applies.
        $pid = (int)$row['pid'];
        if ($pid <= 0) {
            return true;
        }

        $page = BackendUtility::getRecord('pages', $pid);

        return $page !== null && $backendUser->doesUserHaveAccess($page, Permission::CONTENT_EDIT);
    }

    /**
     * A stored reference proves that someone allowed to put the file on the page did so; an unsaved one only names
     * a file uid the client sent, and would let an editor walk through every file uid at the installation's expense.
     * The read permission covers file mounts only on a storage the core evaluates permissions for, so a storage that
     * does not is refused here rather than trusted.
     */
    private function isWithinFileMounts(BackendUserAuthentication $backendUser, FileInterface $file): bool
    {
        if ($backendUser->isAdmin()) {
            return true;
        }

        $storage = $file->getStorage();

        return $storage->getEvaluatePermissions() && $storage->isWithinFileMountBoundaries($file);
    }
}
