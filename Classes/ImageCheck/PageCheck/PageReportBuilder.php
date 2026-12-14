<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\Backend\A11yModuleAccess;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Single place deciding whether a backend user may see the check report of a page, so every endpoint exposing it
 * applies the same module access, page access and workspace. Language access is left to the caller.
 */
#[Autoconfigure(public: true)]
final class PageReportBuilder
{
    public function __construct(
        private readonly A11yModuleAccess $moduleAccess,
        private readonly PageImageReferenceCollector $collector,
        private readonly PageCheckService $pageCheckService,
        private readonly Context $context,
    ) {}

    /**
     * @param int|null $contentElementUid only the images of this content element, e.g. for its edit form;
     *        null for the whole page
     */
    public function build(int $pageId, BackendUserAuthentication $backendUser, ?int $contentElementUid = null): PageReportOutcome
    {
        if (!$this->moduleAccess->isGranted($backendUser)) {
            return PageReportOutcome::forbidden();
        }

        $pageRow = BackendUtility::readPageAccess($pageId, $backendUser->getPagePermsClause(Permission::PAGE_SHOW));
        if (!is_array($pageRow)) {
            return PageReportOutcome::forbidden();
        }

        $workspaceId = (int)$this->context->getPropertyFromAspect('workspace', 'id', 0);

        $references = $this->collector->collect($pageId, $workspaceId);
        // Before the checks: they query the database per reference, while the collector reads the page in a few
        // queries.
        if ($contentElementUid !== null) {
            $references = array_values(array_filter(
                $references,
                static fn(CollectedReference $reference): bool => $reference->contentElementUid === $contentElementUid,
            ));
        }

        return PageReportOutcome::ready($this->pageCheckService->check($pageId, $references));
    }
}
