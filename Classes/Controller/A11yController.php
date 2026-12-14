<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Controller;

use FGTCLB\A11yByDefault\Backend\ModuleLanguageSelectorInterface;
use FGTCLB\A11yByDefault\Service\ContentFactsService;
use FGTCLB\A11yByDefault\Service\DeveloperCornerAccessService;
use FGTCLB\A11yByDefault\Service\IssueClassificationService;
use FGTCLB\A11yByDefault\Service\ModuleBreadcrumbServiceInterface;
use FGTCLB\A11yByDefault\Service\ScanEngineLocaleService;
use FGTCLB\A11yByDefault\Service\ScanExtensionCollector;
use FGTCLB\A11yByDefault\Service\ScanExtensions;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Controller\ContextualRecordEditController;
use TYPO3\CMS\Backend\Routing\PreviewUriBuilder;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

#[AsController]
final class A11yController
{
    public const JAVASCRIPT_MODULE = '@fgtclb/a11y-by-default/a11y-module.js';

    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly IssueClassificationService $classificationService,
        private readonly ContentFactsService $contentFactsService,
        private readonly PageRenderer $pageRenderer,
        private readonly LanguageServiceFactory $languageServiceFactory,
        private readonly UriBuilder $uriBuilder,
        private readonly DeveloperCornerAccessService $developerCornerAccessService,
        private readonly ModuleBreadcrumbServiceInterface $moduleBreadcrumbService,
        private readonly ScanEngineLocaleService $scanEngineLocaleService,
        private readonly ScanExtensionCollector $scanExtensionCollector,
        private readonly ModuleLanguageSelectorInterface $moduleLanguageSelector,
    ) {}

    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $pageUid = (int)($request->getQueryParams()['id'] ?? 0);

        $previewUri = '';
        $contentMetadata = [];
        $contentFacts = [];
        $pageRecord = false;
        $languageSelection = null;

        if ($pageUid > 0) {
            $languageSelection = $this->moduleLanguageSelector->resolve($request, $pageUid);
            $builtUri = PreviewUriBuilder::create($pageUid)->withLanguage($languageSelection->selectedId)->buildUri();
            $previewUri = $builtUri !== null ? (string)$builtUri : '';
            $contentMetadata = $this->classificationService->getPageContentMetadata($pageUid, $languageSelection->selectedId);
            $contentFacts = $this->contentFactsService->getContentFacts($pageUid, $languageSelection->selectedId);
            $permsClause = $GLOBALS['BE_USER']->getPagePermsClause(Permission::PAGE_SHOW);
            $pageRecord = BackendUtility::readPageAccess($pageUid, $permsClause);
        }

        $languageService = $this->languageServiceFactory->createFromUserPreferences($GLOBALS['BE_USER']);
        $scanExtensions = $this->scanExtensionCollector->collect($pageUid, $request);
        $resolvedRules = $this->resolveClassificationRules($scanExtensions, $languageService);
        $contextualEditModuleUrl = $this->buildContextualEditModuleUrl();
        $hasDeveloperCornerAccess = $this->developerCornerAccessService->hasAccess($GLOBALS['BE_USER']);

        $this->pageRenderer->loadJavaScriptModule(self::JAVASCRIPT_MODULE);
        $this->pageRenderer->loadJavaScriptModule('@typo3/backend/element/progress-bar-element.js');
        if ($contextualEditModuleUrl !== null) {
            $this->pageRenderer->loadJavaScriptModule('@typo3/backend/element/contextual-record-edit-trigger.js');
        }
        $this->pageRenderer->addInlineLanguageLabelFile('EXT:a11y_by_default/Resources/Private/Language/locallang.xlf');
        $this->pageRenderer->addInlineLanguageLabelFile('EXT:a11y_by_default/Resources/Private/Language/locallang_decorative_scan.xlf');
        $this->pageRenderer->addInlineSettingArray('a11yByDefault', [
            'classificationRules' => $resolvedRules,
            'contextualEditModuleUrl' => $contextualEditModuleUrl,
        ]);

        $moduleTemplate = $this->moduleTemplateFactory->create($request);
        $this->setModuleTitleAndMetaInformation($moduleTemplate, $languageService, $pageRecord);
        if ($languageSelection !== null && $languageSelection->hasChoice()) {
            $this->moduleLanguageSelector->addToDocHeader($moduleTemplate, $languageSelection, $pageUid, $languageService);
        }
        $moduleTemplate->assignMultiple([
            'pageUid' => $pageUid,
            'scannedLanguage' => $languageSelection?->selected()->title ?? '',
            'previewUri' => $previewUri,
            'contentMetadataJson' => json_encode($contentMetadata, JSON_THROW_ON_ERROR),
            'contentFactsJson' => json_encode($contentFacts, JSON_THROW_ON_ERROR),
            'issueProvidersJson' => json_encode((object)$scanExtensions->issueProviders, JSON_THROW_ON_ERROR),
            'replacedRulesJson' => json_encode((object)$scanExtensions->replacedRules, JSON_THROW_ON_ERROR),
            'hasDeveloperCornerAccess' => $hasDeveloperCornerAccess,
            'axeLocaleUrl' => $this->scanEngineLocaleService->getAxeLocaleUrl($languageService, $request),
            'htmlCsLanguage' => $this->scanEngineLocaleService->getHtmlCsLanguage($languageService),
        ]);

        return $moduleTemplate->renderResponse('A11y/Index');
    }

    /**
     * @param array<string, mixed>|false $pageRecord
     */
    private function setModuleTitleAndMetaInformation(
        ModuleTemplate $moduleTemplate,
        LanguageService $languageService,
        array|false $pageRecord,
    ): void {
        $moduleTitle = $languageService->sL('LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_mod.xlf:mlang_labels_tablabel');
        if ($pageRecord === false) {
            $moduleTemplate->setTitle($moduleTitle);
            return;
        }

        $moduleTemplate->setTitle($moduleTitle, $pageRecord['title']);
        $this->moduleBreadcrumbService->setPageBreadcrumb($moduleTemplate, $pageRecord);
    }

    /**
     * The contextual (side-panel) record edit route was introduced in TYPO3 v14
     * and is not available in v13, which this extension must also support.
     */
    private function buildContextualEditModuleUrl(): ?string
    {
        if (!class_exists(ContextualRecordEditController::class)) {
            return null;
        }

        return (string)$this->uriBuilder->buildUriFromRoute('record_edit_contextual');
    }

    /**
     * @return array<string, array{responsibility: string, hint: string, developerHint?: string, pageLevel?: bool}>
     */
    private function resolveClassificationRules(ScanExtensions $scanExtensions, LanguageService $languageService): array
    {
        $resolvedRules = [];
        foreach ($scanExtensions->classificationRules as $ruleId => $rule) {
            $resolvedRules[$ruleId] = [
                'responsibility' => $rule['responsibility'],
                'hint' => $languageService->sL($rule['hint']),
            ];
            if (isset($rule['developerHint'])) {
                $resolvedRules[$ruleId]['developerHint'] = $languageService->sL($rule['developerHint']);
            }
            if (isset($rule['pageLevel'])) {
                $resolvedRules[$ruleId]['pageLevel'] = $rule['pageLevel'];
            }
        }

        return $resolvedRules;
    }
}
