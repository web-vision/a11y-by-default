<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Exception;

/**
 * An alt text request that must not be answered with a generation. The error key names the label the backend shows,
 * the status code is the one of the HTTP response.
 */
final class AltTextRequestRejectedException extends \RuntimeException
{
    public function __construct(
        public readonly string $errorKey,
        public readonly int $statusCode,
        int $code,
    ) {
        parent::__construct(sprintf('Alt text request rejected: %s.', $errorKey), $code);
    }
}
