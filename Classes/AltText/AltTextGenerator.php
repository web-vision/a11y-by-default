<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\AltText;

use FGTCLB\A11yByDefault\Imaging\ImagePreprocessorInterface;
use FGTCLB\A11yByDefault\Vision\ImageDescriptionResult;
use FGTCLB\A11yByDefault\Vision\VisionServiceFactory;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * The sequence prepare image, resolve language, build prompt, call the vision provider. Shared by the AJAX wizard
 * and the batch command.
 */
final class AltTextGenerator
{
    public function __construct(
        private readonly VisionServiceFactory $visionServiceFactory,
        private readonly RecordLanguageResolver $languageResolver,
        private readonly AltTextPromptBuilder $promptBuilder,
        private readonly ImagePreprocessorInterface $imagePreprocessor,
    ) {}

    public function generate(
        FileInterface $file,
        int $sysLanguageUid,
        int $pid = 0,
        ?Site $explicitSite = null,
    ): ImageDescriptionResult {
        // Resolved first and on its own: getDefault() throws when the provider is unusable, and preparing every
        // image before finding that out would waste a scale and re-encode per image of a batch run.
        $provider = $this->visionServiceFactory->getDefault();

        $processed = $this->imagePreprocessor->prepare($file);
        $prompt = $this->promptBuilder->build($this->languageResolver->resolve($sysLanguageUid, $pid, $explicitSite));

        return $provider->describeImage($processed->data, $processed->mimeType, $prompt);
    }
}
