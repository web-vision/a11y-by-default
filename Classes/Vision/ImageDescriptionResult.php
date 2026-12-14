<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Vision;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final readonly class ImageDescriptionResult
{
    public function __construct(
        public string $description,
        public string $provider,
        public string $model,
        public int $durationMs,
        public int $promptTokens = 0,
        public int $completionTokens = 0,
    ) {}
}
