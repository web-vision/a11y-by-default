<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Configuration;

/**
 * The configured state of the extension configuration, before the effective state of a feature is derived.
 * Read it through {@see FeatureToggles}.
 */
final readonly class ExtensionSettings
{
    public function __construct(
        public bool $aiAltText = false,
        public bool $textContrast = false,
        public bool $fileNameCheck = false,
        public bool $workspaces = false,
        public bool $disableBuiltInImageRules = true,
        public int $suspiciousAltTextMinLength = 5,
        public VisionSettings $vision = new VisionSettings(),
    ) {}

    /**
     * @param array<mixed> $configuration the array of `ExtensionConfiguration->get()`
     */
    public static function fromArray(array $configuration): self
    {
        $defaults = new VisionSettings();
        $features = is_array($configuration['features'] ?? null) ? $configuration['features'] : [];
        $provider = self::string($configuration, 'provider', $defaults->provider);

        return new self(
            aiAltText: self::bool($features, 'aiAltText', false),
            textContrast: self::bool($features, 'textContrast', false),
            fileNameCheck: self::bool($features, 'fileNameCheck', false),
            workspaces: self::bool($features, 'workspaces', false),
            disableBuiltInImageRules: self::bool($configuration, 'disableBuiltInImageRules', true),
            suspiciousAltTextMinLength: max(0, self::int($configuration, 'suspiciousAltTextMinLength', 5)),
            vision: new VisionSettings(
                provider: in_array($provider, VisionSettings::PROVIDERS, true) ? $provider : $defaults->provider,
                ollamaEndpoint: self::string($configuration, 'ollamaEndpoint', $defaults->ollamaEndpoint),
                ollamaModel: self::string($configuration, 'ollamaModel', $defaults->ollamaModel),
                openaiApiKey: self::string($configuration, 'openaiApiKey', $defaults->openaiApiKey),
                openaiModel: self::string($configuration, 'openaiModel', $defaults->openaiModel),
                anthropicApiKey: self::string($configuration, 'anthropicApiKey', $defaults->anthropicApiKey),
                anthropicModel: self::string($configuration, 'anthropicModel', $defaults->anthropicModel),
                timeout: max(1, self::int($configuration, 'timeout', $defaults->timeout)),
                customPrompt: self::string($configuration, 'customPrompt', $defaults->customPrompt),
                defaultSite: self::string($configuration, 'defaultSite', $defaults->defaultSite),
            ),
        );
    }

    /**
     * @param array<mixed> $values
     */
    private static function string(array $values, string $key, string $default): string
    {
        $value = $values[$key] ?? null;
        if (!is_scalar($value) || (string)$value === '') {
            return $default;
        }

        return trim((string)$value);
    }

    /**
     * @param array<mixed> $values
     */
    private static function int(array $values, string $key, int $default): int
    {
        $value = $values[$key] ?? null;
        if (!is_scalar($value) || (string)$value === '') {
            return $default;
        }

        return (int)$value;
    }

    /**
     * @param array<mixed> $values
     */
    private static function bool(array $values, string $key, bool $default): bool
    {
        $value = $values[$key] ?? null;
        if (!is_scalar($value) || (string)$value === '') {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
