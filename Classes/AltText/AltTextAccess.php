<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\AltText;

use FGTCLB\A11yByDefault\Backend\A11yModuleAccess;
use FGTCLB\A11yByDefault\Exception\AltTextRequestRejectedException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Who may have an alt text generated for which record. One rule set for the button and the route behind it, so the
 * button never shows where the route would refuse.
 *
 * - Every request needs access to the accessibility module, the right to edit the record and its page, and read
 *   access to the file. The core does not check the file when a reference is saved, so a stored reference proves
 *   nothing about it.
 * - A new, unsaved reference names a file uid the client sent, so its file also has to lie within the user's file
 *   mounts.
 */
#[Autoconfigure(public: true)]
final class AltTextAccess
{
    public function __construct(
        private readonly A11yModuleAccess $moduleAccess,
        private readonly ResourceFactory $resourceFactory,
    ) {}

    /**
     * For the button: whether the route would accept a request for the record.
     */
    public function isGranted(BackendUserAuthentication $backendUser, AltTextRecord $record): bool
    {
        try {
            $this->assertModuleAccess($backendUser);
            $this->assertMayEditRecord($backendUser, $record);
            $this->assertMayUseFile($backendUser, $record, $this->resourceFactory->getFileObject($record->fileUid));
        } catch (\Exception) {
            // A refused check as well as a file that cannot be resolved: the route would not answer either.
            return false;
        }

        return true;
    }

    /**
     * @throws AltTextRequestRejectedException
     */
    public function assertModuleAccess(BackendUserAuthentication $backendUser): void
    {
        // Same release as the module: whoever may not see the accessibility results has no alt text generated.
        if (!$this->moduleAccess->isGranted($backendUser)) {
            throw new AltTextRequestRejectedException('accessDenied', 403, 1797264161);
        }
    }

    /**
     * @throws AltTextRequestRejectedException
     */
    public function assertMayEditRecord(BackendUserAuthentication $backendUser, AltTextRecord $record): void
    {
        if (!$this->mayEditRecord($backendUser, $record)) {
            throw new AltTextRequestRejectedException('accessDenied', 403, 1797253402);
        }
    }

    /**
     * @throws AltTextRequestRejectedException
     */
    public function assertMayUseFile(BackendUserAuthentication $backendUser, AltTextRecord $record, FileInterface $file): void
    {
        if (!$file->getStorage()->checkFileActionPermission('read', $file)) {
            throw new AltTextRequestRejectedException('accessDenied', 403, 1797253403);
        }
        if (!$record->isStored() && !$this->isWithinFileMounts($backendUser, $file)) {
            throw new AltTextRequestRejectedException('accessDenied', 403, 1797253404);
        }
    }

    private function mayEditRecord(BackendUserAuthentication $backendUser, AltTextRecord $record): bool
    {
        if ($backendUser->isAdmin()) {
            return true;
        }

        if (!$backendUser->check('tables_modify', $record->table) || !$backendUser->checkLanguageAccess($record->languageUid)) {
            return false;
        }

        // `sys_file_metadata` has no page context; for it the file permission is the boundary that applies.
        if ($record->pid <= 0) {
            return true;
        }

        $page = BackendUtility::getRecord('pages', $record->pid);

        return $page !== null && $backendUser->doesUserHaveAccess($page, Permission::CONTENT_EDIT);
    }

    /**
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
