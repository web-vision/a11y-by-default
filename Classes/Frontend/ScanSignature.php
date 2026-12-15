<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Frontend;

use TYPO3\CMS\Core\Crypto\HashService;

/**
 * The query parameter that tells the frontend a request is the page scan of a backend user. Valid only for the
 * backend user and the page it was signed for, so a visitor, another backend user or another page cannot use it.
 */
final class ScanSignature
{
    public const PARAMETER = 'tx_a11ybydefault_scan';

    private const ADDITIONAL_SECRET = 'a11y-by-default-scan';

    public function __construct(
        private readonly HashService $hashService,
    ) {}

    public function forPage(int $backendUserId, int $pageId): string
    {
        return $this->hashService->hmac($this->signedString($backendUserId, $pageId), self::ADDITIONAL_SECRET);
    }

    public function isValid(string $signature, int $backendUserId, int $pageId): bool
    {
        return $signature !== ''
            && $backendUserId > 0
            && $this->hashService->validateHmac($this->signedString($backendUserId, $pageId), self::ADDITIONAL_SECRET, $signature);
    }

    private function signedString(int $backendUserId, int $pageId): string
    {
        return $backendUserId . ':' . $pageId;
    }
}
