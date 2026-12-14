<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FormEngine\Container;

use FGTCLB\A11yByDefault\FormEngine\FormDataValue;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\FindingLineFactory;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageReportBuilder;
use FGTCLB\A11yByDefault\PageCheck\FindingPresentation;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;

/**
 * The box above the tabs of a content element: the findings of its images, freshly checked on every load, in the
 * rendering of the page module. The core container classes of both supported core versions put it in front of
 * their own output.
 */
#[Autoconfigure(public: true)]
final class ContentElementFindingsBox
{
    private const LANGUAGE_FILE = 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_formengine.xlf:';

    public function __construct(
        private readonly PageReportBuilder $reportBuilder,
        private readonly FindingLineFactory $lineFactory,
        private readonly BackendViewFactory $viewFactory,
    ) {}

    /**
     * @param array<string, mixed> $result render result of the core container
     * @param array<string, mixed> $data form data of the content element
     * @return array<string, mixed>
     */
    public function prepend(array $result, array $data, BackendUserAuthentication $backendUser, LanguageService $languageService): array
    {
        $uid = $data['vanillaUid'] ?? ($data['databaseRow']['uid'] ?? 0);
        $request = $data['request'] ?? null;
        if ((!is_int($uid) && !ctype_digit((string)$uid)) || (int)$uid <= 0 || !$request instanceof ServerRequestInterface) {
            return $result;
        }

        $outcome = $this->reportBuilder->build((int)($data['effectivePid'] ?? 0), $backendUser, (int)$uid);
        $report = $outcome->report;
        // Without images there is nothing this box could check; a green box on every text element would be noise.
        if ($report === null || !$report->hasImages) {
            return $result;
        }

        $lines = [];
        foreach ($report->findings as $finding) {
            $lines[] = $this->lineFactory->create($finding->result, $languageService) + [
                'image' => $finding->reference->fileReference->getName(),
            ];
        }
        $hasOpenItems = $lines !== [] || $report->incomplete;

        $view = $this->viewFactory->create($request, ['fgtclb/a11y-by-default']);
        $view->assignMultiple([
            'uid' => (int)$uid,
            'callout' => FindingPresentation::callout($hasOpenItems),
            'icon' => $hasOpenItems ? 'actions-exclamation-circle' : 'actions-check-circle',
            'title' => $languageService->sL(self::LANGUAGE_FILE . ($lines !== [] ? 'box.title.findings' : 'box.title.none')),
            'imageLabel' => $languageService->sL(self::LANGUAGE_FILE . 'box.image'),
            'incomplete' => $report->incomplete,
            'incompleteLabel' => $languageService->sL(self::LANGUAGE_FILE . 'box.incomplete'),
            'findings' => $lines,
            'language' => FormDataValue::firstSelectedUid($data['databaseRow']['sys_language_uid'] ?? 0),
        ]);

        $result['html'] = $view->render('FormEngine/FindingsBox') . ($result['html'] ?? '');
        $result['javaScriptModules'][] = JavaScriptModuleInstruction::create('@typo3/backend/element/icon-element.js');

        return $result;
    }
}
