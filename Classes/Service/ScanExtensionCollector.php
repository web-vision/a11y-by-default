<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Service;

use FGTCLB\A11yByDefault\Event\ModifyScanSettingsEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;

final class ScanExtensionCollector
{
    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly IssueClassificationService $issueClassificationService,
    ) {}

    /**
     * @param int|null $language the one language the scan covers, see {@see ModifyScanSettingsEvent::getLanguage()}
     * @param list<int> $languagesInView the languages the view shows next to each other
     */
    public function collect(int $pageUid, ServerRequestInterface $request, ?int $language = null, array $languagesInView = []): ScanExtensions
    {
        $event = new ModifyScanSettingsEvent($pageUid, $request, $language, $languagesInView);
        $this->eventDispatcher->dispatch($event);
        $issueProviders = $event->getIssueProviders();

        return new ScanExtensions(
            $issueProviders,
            // The union operator keeps the left-hand key, so built-in rules must come first to stay authoritative.
            $this->issueClassificationService->getClassificationRules() + $event->getClassificationRules(),
            // An unregistered provider is never fetched, so it can never be reported as
            // failed either: its replacement would hide the rule with nothing in its place.
            array_filter(
                $event->getReplacedRules(),
                static fn(string $providerIdentifier): bool => isset($issueProviders[$providerIdentifier]),
            ),
        );
    }
}
