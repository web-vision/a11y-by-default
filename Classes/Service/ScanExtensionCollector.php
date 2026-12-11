<?php

declare(strict_types=1);

namespace WebVision\A11yByDefault\Service;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use WebVision\A11yByDefault\Event\ModifyScanSettingsEvent;

final class ScanExtensionCollector
{
    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly IssueClassificationService $issueClassificationService,
    ) {}

    public function collect(int $pageUid, ServerRequestInterface $request): ScanExtensions
    {
        $event = new ModifyScanSettingsEvent($pageUid, $request);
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
