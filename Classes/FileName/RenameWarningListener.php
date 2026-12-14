<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FileName;

use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Http\ApplicationType;
use TYPO3\CMS\Core\Resource\Event\AfterFileRenamedEvent;

/**
 * Warns after a rename about a non descriptive file name. The event fires for every rename, also from the command
 * line and from imports, where a flash message would be meaningless: only a backend request gets one. The event
 * carries no request, so the global one is used, as the core does in its storage permission aspect.
 */
#[AsEventListener(identifier: 'a11y-by-default/file-name/rename')]
#[Autoconfigure(public: true)]
final class RenameWarningListener
{
    public function __construct(
        private readonly FileNameWarningService $warningService,
    ) {}

    public function __invoke(AfterFileRenamedEvent $event): void
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        if (!$request instanceof ServerRequestInterface || !ApplicationType::fromRequest($request)->isBackend()) {
            return;
        }

        $this->warningService->checkAndWarn($event->getFile());
    }
}
