<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\EventListener;

use FGTCLB\A11yByDefault\Backend\A11yModuleAccess;
use FGTCLB\A11yByDefault\Backend\ModuleLanguageSelectorInterface;
use FGTCLB\A11yByDefault\Backend\PageModuleLanguagesInterface;
use FGTCLB\A11yByDefault\Backend\ScanPreviewUri;
use FGTCLB\A11yByDefault\Service\ContentFactsService;
use FGTCLB\A11yByDefault\Service\DeveloperCornerAccessService;
use FGTCLB\A11yByDefault\Service\PublicResourceUrlServiceInterface;
use FGTCLB\A11yByDefault\Service\ScanExtensionCollector;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Controller\Event\ModifyPageLayoutContentEvent;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Page\PageRenderer;

#[AsEventListener(identifier: 'a11y-by-default/page-layout-header')]
final class PageLayoutHeaderListener
{
    public const JAVASCRIPT_MODULE = '@fgtclb/a11y-by-default/page-layout-summary.js';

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

        // One rendered page is scanned, the one of the language the page module shows. Where it shows several (the
        // language comparison view) that is the first of them the user may access, the default language when it is
        // among them. Without such a language there is nothing the user may see.
        $scanLanguage = $this->findScanLanguage($request, $backendUser);
        if ($scanLanguage === null) {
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
        $view->assign('summary', $this->buildSummaryVariables($pageId, $scanLanguage, $request));
        $event->addHeaderContent($view->render('PageLayout/Summary'));
    }

    /**
     * @return array<string, string>
     */
    private function buildSummaryVariables(int $pageId, int $scanLanguage, ServerRequestInterface $request): array
    {
        // The module opens in the scanned language, so it lists the findings the summary counted.
        $moduleUrl = (string)$this->moduleLanguageSelector->moduleUri($pageId, $scanLanguage);
        $previewUri = $this->scanPreviewUri->forPage($pageId, $scanLanguage);
        $axeJsUrl = $this->publicResourceUrlService->getWebPath(
            'EXT:a11y_by_default/Resources/Public/JavaScript/Vendor/axe.min.js',
            $request,
        );
        $contentFacts = $this->contentFactsService->getContentFacts($pageId, $scanLanguage);
        $scanExtensions = $this->scanExtensionCollector->collect($pageId, $request);
        $hasDeveloperCornerAccess = $this->developerCornerAccessService->hasAccess($GLOBALS['BE_USER']);

        return [
            'pageUid' => (string)$pageId,
            'previewUri' => $previewUri,
            'axeJsUrl' => $axeJsUrl,
            'moduleUrl' => $moduleUrl,
            'contentFacts' => json_encode($contentFacts, JSON_THROW_ON_ERROR),
            'classificationRules' => json_encode($scanExtensions->classificationRules, JSON_THROW_ON_ERROR),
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
}
