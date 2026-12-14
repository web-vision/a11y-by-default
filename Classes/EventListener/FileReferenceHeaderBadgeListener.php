<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\EventListener;

use FGTCLB\A11yByDefault\Backend\A11yModuleAccess;
use FGTCLB\A11yByDefault\FormEngine\FormDataValue;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\ReferenceHintsBuilder;
use FGTCLB\A11yByDefault\PageCheck\FindingPresentation;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Backend\Form\Event\ModifyFileReferenceControlsEvent;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * A badge per impact level in the header of an image reference, so its findings show without opening the
 * reference. Same findings and words as the hint box inside it; users without access to the accessibility module
 * see nothing.
 */
#[AsEventListener(identifier: 'a11y-by-default/file-reference-header-badges')]
final class FileReferenceHeaderBadgeListener
{
    private const HINTS_FIELD = 'tx_a11ybydefault_hints';
    private const LANGUAGE_FILE = 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_formengine.xlf:';

    public function __construct(
        private readonly ReferenceHintsBuilder $builder,
        private readonly A11yModuleAccess $moduleAccess,
        private readonly BackendViewFactory $viewFactory,
        private readonly LoggerInterface $logger,
    ) {}

    public function __invoke(ModifyFileReferenceControlsEvent $event): void
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        $record = $event->getRecord();
        $uid = $record['uid'] ?? 0;
        $elementData = $event->getElementData();
        $request = $elementData['request'] ?? null;
        // An unsaved reference has nothing stored that could be checked. A virtual one is the default language
        // reference shown in a translated element; its own form gets the badge.
        if ($event->isVirtual()
            || (!is_int($uid) && !ctype_digit((string)$uid))
            || !$backendUser instanceof BackendUserAuthentication
            || !$this->moduleAccess->isGranted($backendUser)
            || !$request instanceof ServerRequestInterface
        ) {
            return;
        }
        // The badges summarise the hint field, so an integrator who switches the field off through TCEFORM
        // switches them off too.
        if ($elementData['pageTsConfig']['TCEFORM.']['sys_file_reference.'][self::HINTS_FIELD . '.']['disabled'] ?? false) {
            return;
        }

        $languageService = $this->getLanguageService();
        // A badge must never cost the editor the form.
        try {
            $hints = $this->builder->build(
                (int)$uid,
                FormDataValue::firstSelectedUid($record['sys_language_uid'] ?? 0),
                (int)($elementData['effectivePid'] ?? $record['pid'] ?? 0),
                $languageService,
            );
            if ($hints === null) {
                return;
            }

            $badges = $this->badges($hints['findings'], $languageService);
            $details = array_column($hints['findings'], 'message');
            // A failed check would otherwise leave a clean header behind.
            if ($hints['incomplete']) {
                $badges[] = [
                    'badge' => FindingPresentation::forImpact('moderate')['badge'],
                    'text' => $languageService->sL(self::LANGUAGE_FILE . 'badge.incomplete'),
                ];
                $details[] = $hints['incompleteLabel'];
            }

            $view = $this->viewFactory->create($request, ['fgtclb/a11y-by-default']);
            $view->assignMultiple([
                'badges' => $badges,
                'summary' => implode(', ', array_column($badges, 'text')),
                'details' => implode(' · ', $details),
                'label' => $languageService->sL(self::LANGUAGE_FILE . 'badge.label'),
            ]);
            // The core renders its own controls first and every other key in a group of its own behind them.
            $event->setControls($event->getControls() + ['a11yByDefault' => $view->render('FormEngine/ReferenceHeaderBadges')]);
        } catch (\Throwable $exception) {
            $this->logger->warning('Accessibility badges for sys_file_reference {uid} could not be rendered: {message}', [
                'uid' => $uid,
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);
        }
    }

    /**
     * @param list<array{impact: string, icon: string, badge: string, severityLabel: string, message: string}> $findings
     * @return list<array{badge: string, text: string}> worst first
     */
    private function badges(array $findings, LanguageService $languageService): array
    {
        $countLabel = $languageService->sL(self::LANGUAGE_FILE . 'badge.count');
        $badges = [];
        foreach (FindingPresentation::impacts() as $impact) {
            $group = array_values(array_filter($findings, static fn(array $finding): bool => $finding['impact'] === $impact));
            if ($group !== []) {
                $badges[] = ['badge' => $group[0]['badge'], 'text' => sprintf($countLabel, count($group), $group[0]['severityLabel'])];
            }
        }

        return $badges;
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
