<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Vision;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final readonly class StructuredVisionResult
{
    /**
     * @param array<mixed> $data decoded top-level JSON object of the answer
     */
    public function __construct(
        public array $data,
        public string $provider,
        public string $model,
        public int $durationMs,
        public int $promptTokens = 0,
        public int $completionTokens = 0,
    ) {}
}
