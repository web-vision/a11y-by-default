<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\EventListener;

use FGTCLB\A11yByDefault\Backend\BackendViewLanguagesInterface;
use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Event\ModifyScanSettingsEvent;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Registers the image findings as an issue provider of the page scan. The scan then counts them with its own
 * findings, shows them in the module and never reports the page as clean when they could not be fetched.
 *
 * With the setting `disableBuiltInImageRules` (default: on) the provider also replaces the image text rules of the
 * page scan for the images whose stored texts carry the defect and which it reports itself. The scan keeps the
 * findings of images without a content element, of template defects and of images the provider does not report, and
 * drops nothing when the provider did not answer.
 *
 * In the page module and in the accessibility module the URL carries the languages the view shows, so the list,
 * its counts and the button "Check again" (which fetches this URL again) stay within them. Elsewhere the findings
 * of all languages are listed, each labelled with its language. A scan of one language column of the language
 * comparison view gets the findings of that language, and the languages of all columns as `shown`.
 */
#[AsEventListener(identifier: 'a11y-by-default/image-check-scan-settings')]
final class ImageCheckScanSettingsListener
{
    public const PROVIDER_IDENTIFIER = 'image-check';

    public function __construct(
        private readonly UriBuilder $uriBuilder,
        private readonly BackendViewLanguagesInterface $viewLanguages,
        private readonly FeatureToggles $featureToggles,
    ) {}

    public function __invoke(ModifyScanSettingsEvent $event): void
    {
        $parameters = ['id' => $event->getPageUid()];
        $language = $event->getLanguage();
        if ($language !== null) {
            $parameters['languages'] = (string)$language;
            // What the other columns of the view list is no finding "in another language".
            $parameters['shown'] = implode(',', $event->getLanguagesInView() ?: [$language]);
        } else {
            $languages = $this->viewLanguages->visible($event->getRequest());
            if ($languages !== null) {
                $parameters['languages'] = implode(',', $languages);
            }
        }

        $event->addIssueProvider(
            self::PROVIDER_IDENTIFIER,
            (string)$this->uriBuilder->buildUriFromRoute('ajax_a11y_by_default_page_issues', $parameters),
        );

        if (!$this->featureToggles->disableBuiltInImageRules()) {
            return;
        }
        // The image data checks judge the same texts from the database (redundant-alt-title, suspicious-alt-text).
        // Without the replacement one defect is listed twice, once by each check.
        // A rule another extension already replaced stays with that extension.
        $replacedRules = $event->getReplacedRules();
        foreach (ModifyScanSettingsEvent::REPLACEABLE_RULES as $ruleId) {
            if (!isset($replacedRules[$ruleId])) {
                $event->replaceRule($ruleId, self::PROVIDER_IDENTIFIER);
            }
        }
    }
}
