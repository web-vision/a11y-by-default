<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\EventListener;

use FGTCLB\A11yByDefault\Frontend\ContentElementMarkers;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Frontend\Event\BeforePageCacheIdentifierIsHashedEvent;

/**
 * Gives the page of a scan with content element markers a page cache entry of its own. The scan request disables
 * the page cache; should another extension enable it again, the page with markers is still never delivered to a
 * request without them.
 */
#[AsEventListener(identifier: 'a11y-by-default/separate-page-cache-of-scan')]
final class SeparatePageCacheOfScanListener
{
    public function __invoke(BeforePageCacheIdentifierIsHashedEvent $event): void
    {
        if ($event->getRequest()->getAttribute(ContentElementMarkers::REQUEST_ATTRIBUTE) !== true) {
            return;
        }

        $event->setPageCacheIdentifierParameters([
            ...$event->getPageCacheIdentifierParameters(),
            ContentElementMarkers::REQUEST_ATTRIBUTE => true,
        ]);
    }
}
