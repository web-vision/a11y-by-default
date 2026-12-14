<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FileName;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Resource\FileInterface;

/**
 * Shared by the upload and the rename listener: tells the editor when an image just received a non descriptive
 * name. Silent as long as the feature switch `features.fileNameCheck` is off.
 */
final class FileNameWarningService
{
    public function __construct(
        private readonly FeatureToggles $featureToggles,
        private readonly FileNameConventionAnalyzer $analyzer,
        private readonly FlashMessageService $flashMessageService,
        private readonly FileNameWarningMessageFactoryInterface $messageFactory,
    ) {}

    public function checkAndWarn(FileInterface $file): void
    {
        if (!$this->featureToggles->fileNameCheckEnabled() || !str_starts_with($file->getMimeType(), 'image/')) {
            return;
        }

        $match = $this->analyzer->match($file->getName());
        if ($match === null) {
            return;
        }

        $this->flashMessageService->getMessageQueueByIdentifier()->enqueue(
            $this->messageFactory->createWarning($file->getName(), $match),
        );
    }
}
