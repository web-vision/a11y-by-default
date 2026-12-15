<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\EventListener;

use FGTCLB\A11yByDefault\Backend\A11yModuleAccess;
use FGTCLB\A11yByDefault\Backend\ModuleLanguageSelectorInterface;
use FGTCLB\A11yByDefault\Backend\PageContent\ModuleNoticeFactory;
use FGTCLB\A11yByDefault\Backend\PageContent\PageContentKind;
use FGTCLB\A11yByDefault\Backend\PageContent\PageContentSourceResolver;
use FGTCLB\A11yByDefault\Backend\PageModuleLanguagesInterface;
use FGTCLB\A11yByDefault\Backend\ScanPreviewUri;
use FGTCLB\A11yByDefault\Service\ClassificationRuleTranslator;
use FGTCLB\A11yByDefault\Service\ContentFactsService;
use FGTCLB\A11yByDefault\Service\DeveloperCornerAccessService;
use FGTCLB\A11yByDefault\Service\PublicResourceUrlServiceInterface;
use FGTCLB\A11yByDefault\Service\ScanEngineLocaleService;
use FGTCLB\A11yByDefault\Service\ScanExtensionCollector;
use FGTCLB\A11yByDefault\Service\ScanExtensions;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Controller\Event\ModifyPageLayoutContentEvent;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;

#[AsEventListener(identifier: 'a11y-by-default/page-layout-header')]
final class PageLayoutHeaderListener
{
    public const JAVASCRIPT_MODULE = '@fgtclb/a11y-by-default/page-layout-summary.js';

    private const ELEMENT_ID = 'a11y-page-summary-app';
    private const ABOVE_THE_PAGE = 'page';

    public function __construct(
        private readonly PageRenderer $pageRenderer,
        private readonly PublicResourceUrlServiceInterface $publicResourceUrlService,
        private readonly ContentFactsService $contentFactsService,
        private readonly ScanExtensionCollector $scanExtensionCollector,
        private readonly DeveloperCornerAccessService $developerCornerAccessService,
        private readonly BackendViewFactory $backendViewFactory,
        private readonly A11yModuleAccess $moduleAccess,
        private readonly PageModuleLanguagesInterface $pageModuleLanguages,
        private readonly ModuleLanguageSelectorInterface $moduleLanguageSelector,
        private readonly ScanPreviewUri $scanPreviewUri,
        private readonly ClassificationRuleTranslator $classificationRuleTranslator,
        private readonly LanguageServiceFactory $languageServiceFactory,
        private readonly ScanEngineLocaleService $scanEngineLocaleService,
        private readonly PageContentSourceResolver $pageContentSourceResolver,
        private readonly ModuleNoticeFactory $moduleNoticeFactory,
    ) {}

    public function __invoke(ModifyPageLayoutContentEvent $event): void
    {
        $request = $event->getRequest();
        $pageId = (int)($request->getQueryParams()['id'] ?? 0);

        if ($pageId <= 0) {
            return;
        }

        // The summary leads into the module, so it follows the module permission. Without it, neither the
        // scripts nor the content facts are loaded.
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if (!$backendUser instanceof BackendUserAuthentication || !$this->moduleAccess->isGranted($backendUser)) {
            return;
        }

        // A page without content of its own gets no scan. The page module of the core already says where the content
        // of a shortcut or a link is; for a mount point and a page without frontend it says nothing, so one line does.
        $contentSource = $this->pageContentSourceResolver->resolve($pageId);
        if (!$contentSource->isScannable()) {
            if (in_array($contentSource->kind, [PageContentKind::MountPoint, PageContentKind::NoFrontend], true)) {
                $view = $this->backendViewFactory->create($request, ['fgtclb/a11y-by-default']);
                $view->assign('notice', $this->moduleNoticeFactory->forPage(
                    $contentSource,
                    $this->findScanLanguage($request, $backendUser) ?? 0,
                    $backendUser,
                ));
                $event->addHeaderContent($view->render('PageLayout/Notice'));
            }
            return;
        }

        $summaries = $this->buildSummaries($pageId, $request, $backendUser);
        if ($summaries === []) {
            return;
        }

        $this->pageRenderer->loadJavaScriptModule(self::JAVASCRIPT_MODULE);
        $this->pageRenderer->loadJavaScriptModule('@typo3/backend/element/progress-bar-element.js');
        $this->pageRenderer->loadJavaScriptModule('@typo3/backend/element/icon-element.js');
        $this->pageRenderer->addInlineLanguageLabelFile('EXT:a11y_by_default/Resources/Private/Language/locallang.xlf');
        $this->pageRenderer->addInlineLanguageLabelFile('EXT:a11y_by_default/Resources/Private/Language/locallang_decorative_scan.xlf');

        // Rendered through the BackendViewFactory, so extensions can add partial
        // paths for the "pageLayoutSummary" place via page TSconfig
        // templates.fgtclb/a11y-by-default.
        $view = $this->backendViewFactory->create($request, ['fgtclb/a11y-by-default']);
        if (isset($summaries[self::ABOVE_THE_PAGE])) {
            $view->assign('summary', $summaries[self::ABOVE_THE_PAGE]);
            $event->addHeaderContent($view->render('PageLayout/Summary'));
            return;
        }

        $view->assignMultiple(['pageUid' => $pageId, 'summaries' => $summaries]);
        $event->addHeaderContent($view->render('PageLayout/ColumnSummaries'));
    }

    /**
     * One summary above the page, or one per language column of the language comparison view. A column of a
     * language the backend user may not access gets none, so nothing of that language reaches the browser.
     *
     * @return array<int|string, array<string, string>> keyed by the language of the column, or by ABOVE_THE_PAGE
     */
    private function buildSummaries(int $pageId, ServerRequestInterface $request, BackendUserAuthentication $backendUser): array
    {
        $columns = $this->pageModuleLanguages->comparisonColumns($request);
        if ($columns === null) {
            // One rendered page is scanned, the one of the language the page module shows. Without a language the
            // user may access there is nothing the user may see.
            $scanLanguage = $this->findScanLanguage($request, $backendUser);
            if ($scanLanguage === null) {
                return [];
            }
            $scanExtensions = $this->scanExtensionCollector->collect($pageId, $request);

            return [
                self::ABOVE_THE_PAGE => [
                    ...$this->buildSummaryVariables($pageId, $request, $scanLanguage, $scanExtensions),
                    'elementId' => self::ELEMENT_ID,
                    'detailsId' => 'a11y-summary-details-' . $pageId,
                    'language' => '',
                    'languageTitle' => '',
                    'contentFacts' => json_encode($this->contentFactsService->getContentFacts($pageId, $scanLanguage), JSON_THROW_ON_ERROR),
                    'headingLevel' => '2',
                    'subHeadingLevel' => '3',
                ],
            ];
        }

        $site = $request->getAttribute('site');
        $languages = array_values(array_filter(
            $columns,
            static fn(int $language): bool => $backendUser->checkLanguageAccess($language),
        ));
        $headingLevel = $this->pageModuleLanguages->comparisonColumnHeadingLevel() + 1;
        $summaries = [];
        foreach ($languages as $language) {
            $scanExtensions = $this->scanExtensionCollector->collect($pageId, $request, $language, $languages);
            $summaries[$language] = [
                ...$this->buildSummaryVariables($pageId, $request, $language, $scanExtensions),
                'elementId' => self::ELEMENT_ID . '-l' . $language,
                'detailsId' => 'a11y-summary-details-' . $pageId . '-l' . $language,
                'language' => (string)$language,
                'languageTitle' => $site instanceof SiteInterface ? $this->languageTitle($site, $language) : (string)$language,
                'contentFacts' => json_encode($this->contentFactsService->getContentFacts($pageId, $language), JSON_THROW_ON_ERROR),
                'headingLevel' => (string)$headingLevel,
                'subHeadingLevel' => (string)($headingLevel + 1),
            ];
        }

        return $summaries;
    }

    /**
     * @return array<string, string>
     */
    private function buildSummaryVariables(int $pageId, ServerRequestInterface $request, int $scanLanguage, ScanExtensions $scanExtensions): array
    {
        // The module opens in the scanned language, so it lists the findings the summary counted.
        $moduleUrl = (string)$this->moduleLanguageSelector->moduleUri($pageId, $scanLanguage);
        $previewUri = $this->scanPreviewUri->forPage($pageId, $scanLanguage);
        $axeJsUrl = $this->publicResourceUrlService->getWebPath(
            'EXT:a11y_by_default/Resources/Public/JavaScript/Vendor/axe.min.js',
            $request,
        );
        $hasDeveloperCornerAccess = $this->developerCornerAccessService->hasAccess($GLOBALS['BE_USER']);
        $languageService = $this->languageServiceFactory->createFromUserPreferences($GLOBALS['BE_USER']);
        $classificationRules = $this->classificationRuleTranslator->translate(
            $scanExtensions->classificationRules,
            $languageService,
        );

        return [
            'pageUid' => (string)$pageId,
            'previewUri' => $previewUri,
            'axeJsUrl' => $axeJsUrl,
            'axeLocaleUrl' => $this->scanEngineLocaleService->getAxeLocaleUrl($languageService, $request),
            'moduleUrl' => $moduleUrl,
            'classificationRules' => json_encode($classificationRules, JSON_THROW_ON_ERROR),
            // An empty map must stay a JSON object, the scan reads it as a record.
            'issueProviders' => json_encode((object)$scanExtensions->issueProviders, JSON_THROW_ON_ERROR),
            'replacedRules' => json_encode((object)$scanExtensions->replacedRules, JSON_THROW_ON_ERROR),
            'hasDeveloperCornerAccess' => $hasDeveloperCornerAccess ? '1' : '0',
        ];
    }

    private function findScanLanguage(ServerRequestInterface $request, BackendUserAuthentication $backendUser): ?int
    {
        foreach ($this->pageModuleLanguages->visible($request) ?? [0] as $language) {
            if ($backendUser->checkLanguageAccess($language)) {
                return $language;
            }
        }

        return null;
    }

    private function languageTitle(SiteInterface $site, int $language): string
    {
        try {
            return $site->getLanguageById($language)->getTitle();
        } catch (\InvalidArgumentException) {
            return (string)$language;
        }
    }
}
