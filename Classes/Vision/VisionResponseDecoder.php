<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Vision;

use FGTCLB\A11yByDefault\Exception\RateLimitedException;
use FGTCLB\A11yByDefault\Exception\VisionAnswerTruncatedException;
use FGTCLB\A11yByDefault\Exception\VisionRefusedException;
use FGTCLB\A11yByDefault\Exception\VisionRequestFailedException;
use FGTCLB\A11yByDefault\Exception\VisionResponseInvalidException;
use Psr\Http\Message\ResponseInterface;

/**
 * Validates the answer of a vision API before anything is read out of it: HTTP status, JSON shape, description
 * present. All providers need the same checks in the same order, the label in the message names the failing
 * service.
 */
final class VisionResponseDecoder
{
    /**
     * Overload responses worth retrying like a 429: Anthropic answers "overloaded_error" with 529, OpenAI
     * sometimes with 503.
     */
    private const RETRYABLE_STATUS_CODES = [429, 503, 529];

    /**
     * @return array<mixed>
     */
    public function decodeResponse(ResponseInterface $response, string $label): array
    {
        $statusCode = $response->getStatusCode();
        $rawBody = (string)$response->getBody();

        if (in_array($statusCode, self::RETRYABLE_STATUS_CODES, true)) {
            throw new RateLimitedException(
                sprintf('%s API returned HTTP %d (rate limited or overloaded): %s', $label, $statusCode, $rawBody),
                1797253388,
                $this->retryAfterSeconds($response),
            );
        }

        if ($statusCode < 200 || $statusCode >= 300) {
            throw new VisionRequestFailedException(
                sprintf('%s API returned HTTP %d: %s', $label, $statusCode, $rawBody),
                1797253389,
            );
        }

        $body = json_decode($rawBody, true);
        if (!is_array($body)) {
            throw new VisionResponseInvalidException(
                sprintf('%s API returned an invalid JSON response.', $label),
                1797253390,
            );
        }

        return $body;
    }

    /**
     * A refused or cut-off answer must end in an error, never in a half sentence saved as alt text. The providers
     * report both differently (`refusal` / `finish_reason: length`, `done_reason: length`), they only translate that
     * into the two flags.
     */
    public function assertAnswerComplete(bool $refused, bool $truncated, string $label): void
    {
        if ($refused) {
            throw new VisionRefusedException(sprintf('%s API refused to answer.', $label), 1797253382);
        }
        if ($truncated) {
            throw new VisionAnswerTruncatedException(sprintf('%s API answer was cut off at the token limit.', $label), 1797253383);
        }
    }

    /**
     * Holding an {@see ImageDescriptionResult} must mean a usable alt text exists, so the description is validated
     * and trimmed before a result is built.
     */
    public function requireDescription(mixed $description, string $label): string
    {
        if (!is_string($description) || trim($description) === '') {
            throw new VisionResponseInvalidException(
                sprintf('%s API response did not contain a description.', $label),
                1797253391,
            );
        }

        return trim($description);
    }

    /**
     * Constrained decoding makes the text valid JSON in the normal case; a model or server that ignores the schema
     * must still end in an error rather than a guess.
     *
     * @return array<mixed>
     */
    public function decodeStructuredJson(mixed $content, string $label): array
    {
        $data = is_string($content) ? json_decode($content, true) : null;
        if (!is_array($data)) {
            throw new VisionResponseInvalidException(
                sprintf('%s API response did not contain a valid JSON object.', $label),
                1797253392,
            );
        }

        return $data;
    }

    /**
     * All APIs answer a rate limit with a Retry-After header of whole seconds. Absent or unparsable means "back off
     * on your own schedule".
     */
    private function retryAfterSeconds(ResponseInterface $response): ?int
    {
        $header = trim($response->getHeaderLine('Retry-After'));

        return ctype_digit($header) ? (int)$header : null;
    }
}
