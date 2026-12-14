<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\EventListener;

use FGTCLB\A11yByDefault\Event\ModifyScanSettingsEvent;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Registers the image findings as an issue provider of the page scan. The scan then counts them with its own
 * findings, shows them in the module and never reports the page as clean when they could not be fetched.
 */
#[AsEventListener(identifier: 'a11y-by-default/image-check-scan-settings')]
final class ImageCheckScanSettingsListener
{
    public const PROVIDER_IDENTIFIER = 'image-check';

    public function __construct(
        private readonly UriBuilder $uriBuilder,
    ) {}

    public function __invoke(ModifyScanSettingsEvent $event): void
    {
        $event->addIssueProvider(
            self::PROVIDER_IDENTIFIER,
            (string)$this->uriBuilder->buildUriFromRoute('ajax_a11y_by_default_page_issues', ['id' => $event->getPageUid()]),
        );
    }
}
