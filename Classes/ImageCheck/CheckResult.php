<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck;

/**
 * `$message` is a fixed English text for logs, never shown to editors: a translated text would freeze the language
 * of whoever ran the check. User interfaces translate the finding from `$checkIdentifier` and `$details`.
 */
final readonly class CheckResult
{
    /**
     * @param array<string, mixed>|null $details
     */
    public function __construct(
        public string $checkIdentifier,
        public int $fileUid,
        public ?int $fileReferenceUid,
        public CheckScope $scope,
        public CheckSeverity $severity,
        public string $message,
        public ?array $details = null,
    ) {}
}
