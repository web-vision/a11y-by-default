<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\AltText;

use FGTCLB\A11yByDefault\Exception\AltTextRequestRejectedException;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceFactory;

/**
 * Turns the parameters of an alt text request into the image to describe, and refuses the request when the backend
 * user may not have it generated.
 *
 * Being logged in is not enough: every request sends the image to an external service and bills the installation
 * for it. Who may is decided by {@see AltTextAccess}, which the button at the field follows as well.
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
        private readonly AltTextAccess $access,
    ) {}

    /**
     * @param array<string, mixed> $queryParams
     * @throws AltTextRequestRejectedException
     */
    public function resolve(array $queryParams, BackendUserAuthentication $backendUser): ResolvedAltTextRequest
    {
        $this->access->assertModuleAccess($backendUser);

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

        $record = new AltTextRecord($table, $recordUid, $fileUid, (int)$row['pid'], (int)$row['sys_language_uid']);
        $this->access->assertMayEditRecord($backendUser, $record);

        $file = $this->loadFile($fileUid);
        $this->access->assertMayUseFile($backendUser, $record, $file);
        if ($file->getType() !== self::FILETYPE_IMAGE) {
            throw new AltTextRequestRejectedException('notAnImage', 400, 1797253405);
        }

        return new ResolvedAltTextRequest($file, $table, $recordUid, $record->languageUid, $record->pid);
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
}
