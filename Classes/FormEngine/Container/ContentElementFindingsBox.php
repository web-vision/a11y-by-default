<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FormEngine\Container;

use FGTCLB\A11yByDefault\FormEngine\FormDataValue;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\FindingLineFactory;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageReportBuilder;
use FGTCLB\A11yByDefault\PageCheck\FindingPresentation;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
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
        private readonly LoggerInterface $logger,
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

        try {
            $viewData = $this->viewData((int)$uid, $data, $backendUser, $languageService);
        } catch (\Throwable $exception) {
            // A broken reference or check must never take the edit form down: the editor still gets the core form.
            $this->logger->error('The accessibility findings box for tt_content {uid} could not be built: {message}', [
                'uid' => (int)$uid,
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);
            $viewData = $this->assemble((int)$uid, $data, $languageService, [], true);
        }
        if ($viewData === null) {
            return $result;
        }

        try {
            $html = $this->viewFactory->create($request, ['fgtclb/a11y-by-default'])
                ->assignMultiple($viewData)
                ->render('FormEngine/FindingsBox');
        } catch (\Throwable $exception) {
            $this->logger->error('The accessibility findings box for tt_content {uid} could not be rendered: {message}', [
                'uid' => (int)$uid,
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);

            return $result;
        }

        $result['html'] = $html . ($result['html'] ?? '');
        $result['javaScriptModules'][] = JavaScriptModuleInstruction::create('@typo3/backend/element/icon-element.js');

        return $result;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null null when the element has no images and so no box
     */
    private function viewData(int $uid, array $data, BackendUserAuthentication $backendUser, LanguageService $languageService): ?array
    {
        $outcome = $this->reportBuilder->build((int)($data['effectivePid'] ?? 0), $backendUser, $uid);
        $report = $outcome->report;
        // Without images there is nothing this box could check; a green box on every text element would be noise.
        if ($report === null || !$report->hasImages) {
            return null;
        }

        $lines = [];
        foreach ($report->findings as $finding) {
            $lines[] = $this->lineFactory->create($finding->result, $languageService) + [
                'image' => $finding->reference->fileReference->getName(),
            ];
        }

        return $this->assemble($uid, $data, $languageService, $lines, $report->incomplete);
    }

    /**
     * @param array<string, mixed> $data
     * @param list<array<string, mixed>> $lines
     * @return array<string, mixed>
     */
    private function assemble(int $uid, array $data, LanguageService $languageService, array $lines, bool $incomplete): array
    {
        $hasOpenItems = $lines !== [] || $incomplete;
        $titleKey = match (true) {
            $lines !== [] => 'box.title.findings',
            $incomplete => 'box.title.incomplete',
            default => 'box.title.none',
        };

        return [
            'uid' => $uid,
            'callout' => FindingPresentation::callout($hasOpenItems),
            'icon' => $hasOpenItems ? 'actions-exclamation-circle' : 'actions-check-circle',
            'title' => $languageService->sL(self::LANGUAGE_FILE . $titleKey),
            'imageLabel' => $languageService->sL(self::LANGUAGE_FILE . 'box.image'),
            'incomplete' => $incomplete,
            'incompleteLabel' => $languageService->sL(self::LANGUAGE_FILE . 'box.incomplete'),
            'findings' => $lines,
            'language' => FormDataValue::firstSelectedUid($data['databaseRow']['sys_language_uid'] ?? 0),
        ];
    }
}
