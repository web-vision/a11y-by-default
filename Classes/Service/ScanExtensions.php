<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Service;

final class ScanExtensions
{
    /**
     * @param array<string, string> $issueProviders
     * @param array<string, array{responsibility: string, hint: string, developerHint?: string, pageLevel?: bool}> $classificationRules
     * @param array<string, string> $replacedRules rule id => provider identifier
     */
    public function __construct(
        public readonly array $issueProviders,
        public readonly array $classificationRules,
        public readonly array $replacedRules,
    ) {}
}
