<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\EventListener;

use FGTCLB\A11yByDefault\Backend\PageModuleLanguagesInterface;
use FGTCLB\A11yByDefault\Event\ModifyScanSettingsEvent;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Registers the image findings as an issue provider of the page scan. The scan then counts them with its own
 * findings, shows them in the module and never reports the page as clean when they could not be fetched.
 *
 * In the page module the URL carries the languages the page module shows, so the list, its counts and the button
 * "Check again" (which fetches this URL again) stay within them. Elsewhere, e.g. in the accessibility module, which
 * has no language selection, the findings of all languages are listed, each labelled with its language.
 */
#[AsEventListener(identifier: 'a11y-by-default/image-check-scan-settings')]
final class ImageCheckScanSettingsListener
{
    public const PROVIDER_IDENTIFIER = 'image-check';

    public function __construct(
        private readonly UriBuilder $uriBuilder,
        private readonly PageModuleLanguagesInterface $pageModuleLanguages,
    ) {}

    public function __invoke(ModifyScanSettingsEvent $event): void
    {
        $parameters = ['id' => $event->getPageUid()];
        $languages = $this->pageModuleLanguages->visible($event->getRequest());
        if ($languages !== null) {
            $parameters['languages'] = implode(',', $languages);
        }

        $event->addIssueProvider(
            self::PROVIDER_IDENTIFIER,
            (string)$this->uriBuilder->buildUriFromRoute('ajax_a11y_by_default_page_issues', $parameters),
        );
    }
}
