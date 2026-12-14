<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Vision;

/**
 * A vision provider that answers with a JSON object following a given schema.
 */
interface StructuredOutputProviderInterface
{
    /**
     * @param array<string, mixed> $schema JSON schema the answer has to follow
     */
    public function generateStructured(
        string $imageData,
        string $mimeType,
        string $prompt,
        array $schema,
        string $schemaName,
    ): StructuredVisionResult;
}
