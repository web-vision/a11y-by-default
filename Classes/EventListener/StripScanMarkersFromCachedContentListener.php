<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\EventListener;

use FGTCLB\A11yByDefault\Frontend\ContentElementMarkers;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Frontend\ContentObject\Event\BeforeStdWrapContentStoredInCacheEvent;

/**
 * Keeps the content element markers out of content cached through "stdWrap.cache": TYPO3 13 stores it even in a
 * request with disabled caching, and the next visitor would get it from there. The scan gets no markers inside
 * such content on TYPO3 13.
 */
#[AsEventListener(identifier: 'a11y-by-default/strip-scan-markers-from-cached-content')]
final class StripScanMarkersFromCachedContentListener
{
    public function __construct(
        private readonly ContentElementMarkers $contentElementMarkers,
    ) {}

    public function __invoke(BeforeStdWrapContentStoredInCacheEvent $event): void
    {
        $request = $event->getContentObjectRenderer()->getRequest();
        if ($request->getAttribute(ContentElementMarkers::REQUEST_ATTRIBUTE) === true) {
            $event->setContent($this->contentElementMarkers->strip((string)$event->getContent()));
        }
    }
}
