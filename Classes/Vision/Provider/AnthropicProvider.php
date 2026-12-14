<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Vision\Provider;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Exception\VisionAnswerTruncatedException;
use FGTCLB\A11yByDefault\Exception\VisionRefusedException;
use FGTCLB\A11yByDefault\Vision\ImageDescriptionResult;
use FGTCLB\A11yByDefault\Vision\StructuredOutputProviderInterface;
use FGTCLB\A11yByDefault\Vision\StructuredVisionResult;
use FGTCLB\A11yByDefault\Vision\VisionProviderInterface;
use FGTCLB\A11yByDefault\Vision\VisionResponseDecoder;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\RequestFactory;

final class AnthropicProvider implements VisionProviderInterface, StructuredOutputProviderInterface
{
    private const LABEL = 'Anthropic';
    private const ENDPOINT = 'https://api.anthropic.com/v1/messages';
    private const API_VERSION = '2023-06-01';

    /**
     * The ceiling counts thinking and text together. The alt text itself is short, its length is limited by the
     * prompt and the TCA check; the room is for models that think before they answer, which would otherwise end
     * inside their thinking and return no text.
     */
    private const MAX_OUTPUT_TOKENS = 4000;

    /**
     * A schema-bound answer lists every text line with a box, so it is far longer than an alt text. Truncated JSON
     * is an error, not a partial result, which is why the ceiling is generous.
     */
    private const STRUCTURED_MAX_OUTPUT_TOKENS = 16000;

    /**
     * Models that accept `output_config.effort`: the 4.6 generation and everything newer. Older models answer a
     * request carrying it with HTTP 400, and the model name is part of the extension configuration.
     */
    private const EFFORT_MODEL_PATTERN = '/^claude-(?:(?:opus|sonnet|haiku)-(?:4-[6-9]|[5-9])|fable-|mythos-)/';

    public function __construct(
        private readonly RequestFactory $requestFactory,
        private readonly FeatureToggles $featureToggles,
        private readonly VisionResponseDecoder $decoder,
    ) {}

    /**
     * No `temperature` and no forced `tool_choice`: current Anthropic models reject both with HTTP 400. The effort
     * is `low` because a one-sentence description does not need adaptive thinking at the model's default depth.
     */
    public function describeImage(string $imageData, string $mimeType, string $prompt): ImageDescriptionResult
    {
        $start = hrtime(true);
        $model = $this->model();

        $requestBody = [
            'model' => $model,
            'max_tokens' => self::MAX_OUTPUT_TOKENS,
        ];
        if (preg_match(self::EFFORT_MODEL_PATTERN, $model) === 1) {
            $requestBody['output_config'] = ['effort' => 'low'];
        }
        $requestBody['messages'] = [
            [
                'role' => 'user',
                'content' => [
                    [
                        'type' => 'image',
                        'source' => [
                            'type' => 'base64',
                            'media_type' => $mimeType,
                            'data' => base64_encode($imageData),
                        ],
                    ],
                    ['type' => 'text', 'text' => $prompt],
                ],
            ],
        ];

        $body = $this->decoder->decodeResponse($this->post($requestBody), self::LABEL);
        $this->assertCompleteAnswer($body);

        return new ImageDescriptionResult(
            description: $this->decoder->requireDescription($this->firstTextBlock($body), self::LABEL),
            provider: $this->getProviderName(),
            model: $model,
            durationMs: $this->elapsedMsSince($start),
            promptTokens: (int)($body['usage']['input_tokens'] ?? 0),
            completionTokens: (int)($body['usage']['output_tokens'] ?? 0),
        );
    }

    public function generateStructured(
        string $imageData,
        string $mimeType,
        string $prompt,
        array $schema,
        string $schemaName,
    ): StructuredVisionResult {
        $start = hrtime(true);
        $model = $this->model();

        $body = $this->decoder->decodeResponse(
            $this->post([
                'model' => $model,
                'max_tokens' => self::STRUCTURED_MAX_OUTPUT_TOKENS,
                'output_config' => ['format' => ['type' => 'json_schema', 'schema' => $schema]],
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => [
                            [
                                'type' => 'image',
                                'source' => [
                                    'type' => 'base64',
                                    'media_type' => $mimeType,
                                    'data' => base64_encode($imageData),
                                ],
                                // A silently downscaled image would shift every returned coordinate; a 400 is the
                                // better failure.
                                'transformations' => ['oversized_image' => 'error'],
                            ],
                            ['type' => 'text', 'text' => $prompt],
                        ],
                    ],
                ],
            ]),
            self::LABEL,
        );
        $this->assertCompleteAnswer($body);

        return new StructuredVisionResult(
            data: $this->decoder->decodeStructuredJson($this->firstTextBlock($body), self::LABEL),
            provider: $this->getProviderName(),
            model: $model,
            durationMs: $this->elapsedMsSince($start),
            promptTokens: (int)($body['usage']['input_tokens'] ?? 0),
            completionTokens: (int)($body['usage']['output_tokens'] ?? 0),
        );
    }

    public function isAvailable(): bool
    {
        return $this->featureToggles->vision()->anthropicApiKey !== '';
    }

    public function getProviderName(): string
    {
        return 'anthropic';
    }

    /**
     * @param array<string, mixed> $requestBody
     */
    private function post(array $requestBody): ResponseInterface
    {
        $settings = $this->featureToggles->vision();

        return $this->requestFactory->request(
            self::ENDPOINT,
            'POST',
            [
                'json' => $requestBody,
                'headers' => [
                    'Content-Type' => 'application/json',
                    'x-api-key' => $settings->anthropicApiKey,
                    'anthropic-version' => self::API_VERSION,
                ],
                'timeout' => $settings->timeout,
                // Guzzle throws on 4xx/5xx by default, so the decoder would never see the 429/529 it retries on.
                'http_errors' => false,
            ],
        );
    }

    private function model(): string
    {
        $model = $this->featureToggles->vision()->anthropicModel;

        return $model !== '' ? $model : 'claude-sonnet-5-5';
    }

    /**
     * A refused or cut-off answer gets its own message instead of reading as an empty description.
     *
     * @param array<mixed> $body
     */
    private function assertCompleteAnswer(array $body): void
    {
        $stopReason = $body['stop_reason'] ?? null;
        if ($stopReason === 'refusal') {
            throw new VisionRefusedException('Anthropic API refused to answer.', 1797253380);
        }
        if ($stopReason === 'max_tokens') {
            throw new VisionAnswerTruncatedException('Anthropic API answer was cut off at the token limit.', 1797253381);
        }
    }

    /**
     * `content` is an ordered list of blocks. On a model that thinks, a thinking block comes first; it has no
     * `text` and is skipped.
     *
     * @param array<mixed> $body
     */
    private function firstTextBlock(array $body): ?string
    {
        foreach ($body['content'] ?? [] as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                return $block['text'];
            }
        }

        return null;
    }

    private function elapsedMsSince(int|float $startNanoseconds): int
    {
        return (int)round((hrtime(true) - $startNanoseconds) / 1_000_000);
    }
}
