<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Configuration;

/**
 * Settings of the vision model that writes alt text suggestions.
 */
final readonly class VisionSettings
{
    public const PROVIDER_OLLAMA = 'ollama';
    public const PROVIDER_OPENAI = 'openai';
    public const PROVIDER_ANTHROPIC = 'anthropic';

    public const PROVIDERS = [
        self::PROVIDER_OLLAMA,
        self::PROVIDER_OPENAI,
        self::PROVIDER_ANTHROPIC,
    ];

    public function __construct(
        public string $provider = self::PROVIDER_OLLAMA,
        public string $ollamaEndpoint = '',
        public string $ollamaModel = 'qwen2.5vl:7b',
        public string $openaiApiKey = '',
        public string $openaiModel = 'gpt-4o',
        public string $anthropicApiKey = '',
        public string $anthropicModel = 'claude-sonnet-5-5',
        public int $timeout = 300,
        public string $customPrompt = '',
        public string $defaultSite = '',
    ) {}
}
