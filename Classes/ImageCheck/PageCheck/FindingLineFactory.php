<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\PageCheck\FindingPresentation;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * One finding as the editor sees it in a form: impact, icon and badge from {@see FindingPresentation}, the
 * severity as text (colour is never the only information), and the message from {@see FindingDescriber}.
 */
#[Autoconfigure(public: true)]
final class FindingLineFactory
{
    private const SEVERITY_LABEL_FILE = 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:';

    public function __construct(
        private readonly FindingDescriber $describer,
    ) {}

    /**
     * @return array{impact: string, icon: string, badge: string, severityLabel: string, message: string}
     */
    public function create(CheckResult $result, LanguageService $languageService): array
    {
        $presentation = FindingPresentation::forCheckSeverity($result->severity->value);

        return [
            'impact' => $presentation['impact'],
            'icon' => $presentation['icon'],
            'badge' => $presentation['badge'],
            'severityLabel' => $languageService->sL(self::SEVERITY_LABEL_FILE . $presentation['labelKey']),
            'message' => $this->describer->describe($result, $languageService),
        ];
    }
}
