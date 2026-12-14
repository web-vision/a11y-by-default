<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\AltText;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Single source of the vision prompt, shared by the AJAX wizard and the batch command so both entry points write
 * alt text with the same instructions.
 */
final class AltTextPromptBuilder
{
    private const DEFAULT_PROMPT = 'Generate a concise, functional alt text for this image, following BITV 2.0 '
        . '/ WCAG 2.1 Success Criterion 1.1.1 (Non-text Content): describe the image\'s informational content '
        . 'and purpose in context, not just its visual appearance. Aim for around 150 characters or fewer '
        . 'where the content allows — this is a target, not a hard limit, so exceed it if the image genuinely '
        . 'needs more to be understood. Do not start with "Image of" or "Picture of". Do not repeat '
        . 'information already given by a nearby caption or title. Do not include the file name. Return only '
        . 'the alt text, with no additional explanation.';

    public function __construct(
        private readonly FeatureToggles $featureToggles,
    ) {}

    public function build(?SiteLanguage $language = null): string
    {
        $custom = trim($this->featureToggles->vision()->customPrompt);
        $prompt = $custom !== '' ? $custom : self::DEFAULT_PROMPT;

        if ($language !== null) {
            // The title of a site language is a freely typed label ("Standard", "Hauptsprache") and unreliable as
            // a language name. The ISO 639-1 code is stable and unambiguous to the model.
            $prompt .= sprintf(
                ' Write the alt text in the language with ISO 639-1 code "%s".',
                $language->getLocale()->getLanguageCode(),
            );
        }

        return $prompt;
    }
}
