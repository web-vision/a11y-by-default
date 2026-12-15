<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\EventListener;

use FGTCLB\A11yByDefault\Frontend\ContentElementMarkers;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Frontend\ContentObject\Event\AfterStdWrapFunctionsExecutedEvent;

/**
 * Wraps every content element the frontend renders in the request of a page scan in its markers. The
 * "tt_content.stdWrap" property this extension adds to the global TypoScript tells the content element rendering
 * apart from any other stdWrap.
 */
#[AsEventListener(identifier: 'a11y-by-default/wrap-content-element-in-scan-markers')]
final class WrapContentElementInScanMarkersListener
{
    public function __construct(
        private readonly ContentElementMarkers $contentElementMarkers,
    ) {}

    public function __invoke(AfterStdWrapFunctionsExecutedEvent $event): void
    {
        $contentObjectRenderer = $event->getContentObjectRenderer();
        if ((string)($event->getConfiguration()[ContentElementMarkers::TYPOSCRIPT_PROPERTY] ?? '') !== '1'
            || $contentObjectRenderer->getCurrentTable() !== 'tt_content'
            || $contentObjectRenderer->getRequest()->getAttribute(ContentElementMarkers::REQUEST_ATTRIBUTE) !== true
        ) {
            return;
        }

        // A translation rendered as overlay of the default language record keeps the uid of that record.
        $record = $contentObjectRenderer->data;
        $uid = (int)($record['_LOCALIZED_UID'] ?? $record['uid'] ?? 0);
        if ($uid > 0) {
            $event->setContent($this->contentElementMarkers->wrap((string)$event->getContent(), $uid));
        }
    }
}
