<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Exception;

/**
 * A provider answered with HTTP 429 (rate limited), 503 or 529 (overloaded). These are the errors worth waiting
 * out: over a few thousand images a hosted vision API reaches one sooner or later, and counting it as a broken
 * image would leave a trail of gaps for a later run.
 */
final class RateLimitedException extends \RuntimeException
{
    public function __construct(
        string $message,
        int $code,
        public readonly ?int $retryAfterSeconds = null,
    ) {
        parent::__construct($message, $code);
    }
}
