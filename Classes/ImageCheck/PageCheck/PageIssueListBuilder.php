<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\ImageCheck\PageCheck\Json\AccessibilityIssueMapper;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * The finding list of a page as the JSON route delivers it, limited to what the backend user may see.
 */
#[Autoconfigure(public: true)]
final class PageIssueListBuilder
{
    public function __construct(
        private readonly PageReportBuilder $reportBuilder,
        private readonly AccessibilityIssueMapper $issueMapper,
        private readonly LanguageServiceFactory $languageServiceFactory,
        private readonly RecordEditPermission $editPermission,
    ) {}

    /**
     * The list leaves the page module inside the page scan, so it never carries the alt texts of languages the
     * user may not edit.
     *
     * @param int|null $contentElementUid only the images of this content element
     * @param list<int>|null $languages only these languages plus "all languages" (-1); null for every language
     * @return list<array<string, mixed>>|null null when the user may not see the report of the page
     */
    public function build(int $pageId, BackendUserAuthentication $backendUser, ?int $contentElementUid, ?array $languages): ?array
    {
        $outcome = $this->reportBuilder->build($pageId, $backendUser, $contentElementUid);
        if ($outcome->report === null) {
            return null;
        }

        return $this->issueMapper->map(
            $outcome->report->withLanguagesFilteredBy(
                static fn(int $languageUid): bool => $backendUser->checkLanguageAccess($languageUid)
                    && ($languages === null || $languageUid === -1 || in_array($languageUid, $languages, true)),
            ),
            $this->languageServiceFactory->createFromUserPreferences($backendUser),
            $this->editPermission->forPage($pageId, $backendUser),
        );
    }
}
