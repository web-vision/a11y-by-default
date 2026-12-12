<?php

declare(strict_types=1);

namespace WebVision\A11yByDefault\EventListener;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Controller\Event\ModifyPageLayoutContentEvent;
use TYPO3\CMS\Backend\Routing\PreviewUriBuilder;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Page\PageRenderer;
use WebVision\A11yByDefault\Service\ContentFactsService;
use WebVision\A11yByDefault\Service\DeveloperCornerAccessService;
use WebVision\A11yByDefault\Service\PublicResourceUrlServiceInterface;
use WebVision\A11yByDefault\Service\ScanExtensionCollector;

#[AsEventListener(identifier: 'a11y-by-default/page-layout-header')]
final class PageLayoutHeaderListener
{
    public function __construct(
        private readonly UriBuilder $uriBuilder,
        private readonly PageRenderer $pageRenderer,
        private readonly PublicResourceUrlServiceInterface $publicResourceUrlService,
        private readonly ContentFactsService $contentFactsService,
        private readonly ScanExtensionCollector $scanExtensionCollector,
        private readonly DeveloperCornerAccessService $developerCornerAccessService,
        private readonly BackendViewFactory $backendViewFactory,
    ) {}

    public function __invoke(ModifyPageLayoutContentEvent $event): void
    {
        $request = $event->getRequest();
        $pageId = (int)($request->getQueryParams()['id'] ?? 0);

        if ($pageId <= 0) {
            return;
        }

        $this->pageRenderer->loadJavaScriptModule('@web-vision/a11y-by-default/page-layout-summary.js');
        $this->pageRenderer->loadJavaScriptModule('@typo3/backend/element/progress-bar-element.js');
        $this->pageRenderer->loadJavaScriptModule('@typo3/backend/element/icon-element.js');
        $this->pageRenderer->addInlineLanguageLabelFile('EXT:a11y_by_default/Resources/Private/Language/locallang.xlf');

        // Rendered through the BackendViewFactory, so extensions can add partial
        // paths for the "pageLayoutSummary" place via page TSconfig
        // templates.web-vision/a11y-by-default.
        $view = $this->backendViewFactory->create($request, ['web-vision/a11y-by-default']);
        $view->assign('summary', $this->buildSummaryVariables($pageId, $request));
        $event->addHeaderContent($view->render('PageLayout/Summary'));
    }

    /**
     * @return array<string, string>
     */
    private function buildSummaryVariables(int $pageId, ServerRequestInterface $request): array
    {
        $moduleUrl = (string)$this->uriBuilder->buildUriFromRoute('web_a11y_by_default', ['id' => $pageId]);
        $previewUri = (string)(PreviewUriBuilder::create($pageId)->buildUri() ?? '');
        $axeJsUrl = $this->publicResourceUrlService->getWebPath(
            'EXT:a11y_by_default/Resources/Public/JavaScript/Vendor/axe.min.js',
            $request,
        );
        $contentFacts = $this->contentFactsService->getContentFacts($pageId);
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
}
