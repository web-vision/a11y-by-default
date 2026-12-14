<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FileName;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Resource\Event\AfterFileCommandProcessedEvent;
use TYPO3\CMS\Core\Resource\FileInterface;

/**
 * Warns after an upload in the file list about a non descriptive file name.
 */
#[AsEventListener(identifier: 'a11y-by-default/file-name/upload')]
#[Autoconfigure(public: true)]
final class UploadWarningListener
{
    public function __construct(
        private readonly FileNameWarningService $warningService,
    ) {}

    public function __invoke(AfterFileCommandProcessedEvent $event): void
    {
        if (!isset($event->getCommand()['upload'])) {
            return;
        }

        $result = $event->getResult();
        // func_upload() returns a list of files, even for a single one.
        $files = $result instanceof FileInterface ? [$result] : (is_array($result) ? $result : []);
        foreach ($files as $file) {
            if ($file instanceof FileInterface) {
                $this->warningService->checkAndWarn($file);
            }
        }
    }
}
