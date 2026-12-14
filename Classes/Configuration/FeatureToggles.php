<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Configuration;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

/**
 * Single, exception-safe entry point to the extension configuration. Ask it, and nothing else, whether a feature
 * is on: it answers the effective state, which is the switch and the technical prerequisite of the feature.
 *
 * `ExtensionConfiguration->get()` throws on an installation whose settings were never saved, so every value falls
 * back to its default instead.
 */
#[Autoconfigure(public: true)]
final class FeatureToggles
{
    private const EXTENSION_KEY = 'a11y_by_default';

    public function __construct(
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly PhpExtensionAvailability $phpExtensionAvailability,
    ) {}

    public function aiAltTextEnabled(): bool
    {
        return $this->settings()->aiAltText;
    }

    /**
     * The measurement reads the pixels through GD, there is no other way, so the switch alone is not enough.
     */
    public function textContrastEnabled(): bool
    {
        return $this->settings()->textContrast && $this->phpExtensionAvailability->isLoaded('gd');
    }

    /**
     * The switch as configured, whether or not its prerequisite is met. For hints that the switch has no effect.
     */
    public function textContrastConfigured(): bool
    {
        return $this->settings()->textContrast;
    }

    public function fileNameCheckEnabled(): bool
    {
        return $this->settings()->fileNameCheck;
    }

    public function disableBuiltInImageRules(): bool
    {
        return $this->settings()->disableBuiltInImageRules;
    }

    public function suspiciousAltTextMinLength(): int
    {
        return $this->settings()->suspiciousAltTextMinLength;
    }

    public function vision(): VisionSettings
    {
        return $this->settings()->vision;
    }

    public function settings(): ExtensionSettings
    {
        try {
            $configuration = $this->extensionConfiguration->get(self::EXTENSION_KEY);
        } catch (\Exception) {
            return new ExtensionSettings();
        }

        return ExtensionSettings::fromArray(is_array($configuration) ? $configuration : []);
    }
}
