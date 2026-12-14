<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\AltText;

use FGTCLB\A11yByDefault\Exception\RateLimitedException;
use FGTCLB\A11yByDefault\Vision\ImageDescriptionResult;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Generates alt text and waits out a rate limit of the provider, for runs over many images. Every failure other
 * than a rate limit passes straight through.
 */
final class RateLimitRetryingGenerator
{
    private const MAX_RETRIES = 3;
    private const BASE_DELAY_SECONDS = 2;

    /**
     * Ceiling on the Retry-After hint of a provider: an unbounded "Retry-After: 3600" would let one image sleep
     * the whole run an hour.
     */
    private const MAX_DELAY_SECONDS = 60;

    public function __construct(
        private readonly AltTextGenerator $altTextGenerator,
        private readonly Sleeper $sleeper,
    ) {}

    /**
     * @param (callable(int): void)|null $onRetry called with the delay in seconds before every wait
     */
    public function generate(
        FileInterface $file,
        int $sysLanguageUid,
        ?Site $explicitSite = null,
        ?callable $onRetry = null,
    ): ImageDescriptionResult {
        $attempt = 0;

        while (true) {
            try {
                // `sys_file_metadata` has no page context, so the language resolves through the site only.
                return $this->altTextGenerator->generate($file, $sysLanguageUid, 0, $explicitSite);
            } catch (RateLimitedException $exception) {
                if ($attempt >= self::MAX_RETRIES) {
                    throw $exception;
                }

                $delay = min(
                    $exception->retryAfterSeconds ?? (self::BASE_DELAY_SECONDS << $attempt),
                    self::MAX_DELAY_SECONDS,
                );
                if ($onRetry !== null) {
                    $onRetry($delay);
                }
                $this->sleeper->sleep($delay);
                $attempt++;
            }
        }
    }
}
