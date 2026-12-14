<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\EventListener;

use FGTCLB\A11yByDefault\TextContrast\TextContrastRepository;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Resource\Event\AfterFileDeletedEvent;
use TYPO3\CMS\Core\Resource\File;

/**
 * Keeps the table of text contrast results from growing: a result is bound to its file and has no use after the
 * file is gone. Runs whether or not the feature is on, so switching it off does not leave stale rows behind.
 */
#[AsEventListener(identifier: 'a11y-by-default/remove-text-contrast-of-deleted-file')]
final class RemoveTextContrastOfDeletedFileListener
{
    public function __construct(
        private readonly TextContrastRepository $repository,
    ) {}

    public function __invoke(AfterFileDeletedEvent $event): void
    {
        $file = $event->getFile();
        if ($file instanceof File) {
            $this->repository->deleteByFileUid($file->getUid());
        }
    }
}
