<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Decides whether a finding gets an edit button. The form would refuse the record anyway, but a button that only
 * leads to an error is worse than none.
 */
#[Autoconfigure(public: true)]
final class RecordEditPermission
{
    /**
     * @return \Closure(CollectedReference): bool
     */
    public function forPage(int $pageId, BackendUserAuthentication $backendUser): \Closure
    {
        $pageRow = BackendUtility::getRecord('pages', $pageId) ?? [];
        $mayEditPageContent = $pageRow !== [] && $backendUser->doesUserHaveAccess($pageRow, Permission::CONTENT_EDIT);

        return static fn(CollectedReference $reference): bool => $mayEditPageContent
            && $backendUser->check('tables_modify', $reference->recordTable)
            && $backendUser->checkLanguageAccess($reference->languageUid);
    }
}
