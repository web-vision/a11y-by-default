<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\ImageCheck\PageCheck\Json\AccessibilityIssueMapper;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;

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
        private readonly SiteFinder $siteFinder,
    ) {}

    /**
     * The list leaves the page module inside the page scan, so it never carries the alt texts of languages the
     * user may not edit.
     *
     * @param int|null $contentElementUid only the images of this content element
     * @param list<int>|null $languages only these languages plus "all languages" (-1); null for every language.
     *        With a limit the list ends in a marker issue with the number of findings in the other languages the
     *        user may access, see {@see AccessibilityIssueMapper::otherLanguagesIssue()}. A language with
     *        `fallbackType: fallback` also shows the default language content elements without a visible
     *        translation in it; their findings are listed for it, marked as to be fixed in the default language.
     * @param list<int>|null $shownLanguages the languages the view shows in all its lists, where this list is one
     *        of several; findings in them do not count as "in other languages". Null for the languages of this list.
     * @return list<array<string, mixed>>|null null when the user may not see the report of the page
     */
    public function build(
        int $pageId,
        BackendUserAuthentication $backendUser,
        ?int $contentElementUid,
        ?array $languages,
        ?array $shownLanguages = null,
    ): ?array {
        $outcome = $this->reportBuilder->build($pageId, $backendUser, $contentElementUid);
        if ($outcome->report === null) {
            return null;
        }

        $languageService = $this->languageServiceFactory->createFromUserPreferences($backendUser);
        $accessible = $outcome->report->withLanguagesFilteredBy(
            static fn(int $languageUid): bool => $backendUser->checkLanguageAccess($languageUid),
        );
        $isFromDefaultLanguage = $this->shownFromDefaultLanguage($pageId, $languages);
        $shown = $languages === null
            ? $accessible
            : $accessible->withReferencesFilteredBy(
                static fn(CollectedReference $reference): bool => $reference->languageUid === -1
                    || in_array($reference->languageUid, $languages, true)
                    || $isFromDefaultLanguage($reference),
            );

        $issues = $this->issueMapper->map(
            $shown,
            $languageService,
            $this->editPermission->forPage($pageId, $backendUser),
            $isFromDefaultLanguage,
        );

        // Only the number leaves the server for the languages the list does not show, never their alt texts.
        $inView = $languages === null || $shownLanguages === null
            ? $shown
            : $accessible->withReferencesFilteredBy(
                static fn(CollectedReference $reference): bool => $reference->languageUid === -1
                    || in_array($reference->languageUid, $languages, true)
                    || in_array($reference->languageUid, $shownLanguages, true)
                    || $isFromDefaultLanguage($reference),
            );
        $others = $this->issueMapper->countIssues($accessible) - $this->issueMapper->countIssues($inView);
        if ($languages !== null && $others > 0) {
            $issues[] = $this->issueMapper->otherLanguagesIssue($others, $languageService);
        }

        return $issues;
    }

    /**
     * A site language with `fallbackType: fallback` renders the content elements of the default language that have
     * no visible translation in it. Their images are on the page of that language, but can only be fixed in the
     * default language record. Where the default language is shown itself, its findings are its own.
     *
     * @param list<int>|null $languages
     * @return \Closure(CollectedReference): bool
     */
    private function shownFromDefaultLanguage(int $pageId, ?array $languages): \Closure
    {
        $fallbackLanguages = [];
        if ($languages !== null && !in_array(0, $languages, true)) {
            try {
                $siteLanguages = $this->siteFinder->getSiteByPageId($pageId)->getAllLanguages();
            } catch (SiteNotFoundException) {
                $siteLanguages = [];
            }
            foreach ($languages as $languageId) {
                if (($siteLanguages[$languageId] ?? null)?->getFallbackType() === 'fallback') {
                    $fallbackLanguages[] = $languageId;
                }
            }
        }

        return static fn(CollectedReference $reference): bool => $reference->languageUid === 0
            && array_diff($fallbackLanguages, $reference->translatedTo) !== [];
    }
}
