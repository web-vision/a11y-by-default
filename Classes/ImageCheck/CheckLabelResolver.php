<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * Translates a label of a check: from the label resource of the check when it implements
 * {@see LabelReferenceProviderInterface}, otherwise, or when the key does not resolve there, from
 * {@see ImageCheckLabels::FILE}.
 */
#[Autoconfigure(public: true)]
final class CheckLabelResolver
{
    public function __construct(
        private readonly CheckRegistry $registry,
    ) {}

    /**
     * Empty when neither the label file of the check nor the built-in one knows the key.
     */
    public function label(LanguageService $languageService, string $checkIdentifier, string $key): string
    {
        $check = $this->registry->findCheck($checkIdentifier);
        if ($check instanceof LabelReferenceProviderInterface) {
            $reference = $check->getLabelReferencePrefix() . $key;
            $label = $languageService->sL($reference);
            // A reference without `LLL:` prefix, such as a translation domain on TYPO3 13, comes back unchanged.
            if ($label !== '' && $label !== $reference) {
                return $label;
            }
        }

        return $languageService->sL(ImageCheckLabels::FILE . $key);
    }
}
