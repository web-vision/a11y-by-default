<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Reports;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\TextContrast\TextContrastLabels;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Status;
use TYPO3\CMS\Reports\StatusProviderInterface;

/**
 * Reports the contradiction "text contrast is switched on, but GD is missing", which otherwise only shows as a
 * missing button. EXT:reports is only suggested: this class is registered by `Configuration/Services.php` when the
 * interface exists, and excluded from the resource scan of `Services.yaml`.
 */
final class TextContrastStatusProvider implements StatusProviderInterface
{
    public function __construct(
        private readonly FeatureToggles $featureToggles,
        private readonly LanguageServiceFactory $languageServiceFactory,
    ) {}

    public function getLabel(): string
    {
        return 'a11y_by_default';
    }

    /**
     * @return list<Status>
     */
    public function getStatus(): array
    {
        if (!$this->featureToggles->textContrastConfigured() || $this->featureToggles->textContrastEnabled()) {
            return [];
        }

        $languageService = $this->languageServiceFactory->createFromUserPreferences($GLOBALS['BE_USER'] ?? null);

        return [
            new Status(
                $languageService->sL(TextContrastLabels::FILE . 'status.gdMissing.title'),
                'GD',
                $languageService->sL(TextContrastLabels::FILE . 'status.gdMissing.message'),
                ContextualFeedbackSeverity::WARNING,
            ),
        ];
    }
}
