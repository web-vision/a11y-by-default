<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Vision\Provider;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Vision\ImageDescriptionResult;
use FGTCLB\A11yByDefault\Vision\StructuredOutputProviderInterface;
use FGTCLB\A11yByDefault\Vision\StructuredVisionResult;
use FGTCLB\A11yByDefault\Vision\VisionProviderInterface;
use FGTCLB\A11yByDefault\Vision\VisionResponseDecoder;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\RequestFactory;

final class OpenAiProvider implements VisionProviderInterface, StructuredOutputProviderInterface
{
    private const LABEL = 'OpenAI';
    private const ENDPOINT = 'https://api.openai.com/v1/chat/completions';

    /**
     * A runaway-cost guard, not a length control: the prompt asks for roughly 150 characters. Goes into
     * `max_completion_tokens`, because `max_tokens` is deprecated and rejected by the o-series models.
     */
    private const MAX_OUTPUT_TOKENS = 300;

    /**
     * `max_completion_tokens` of a reasoning model also counts the hidden reasoning, so 300 can be spent before any
     * text appears. Together with a low `reasoning_effort` this leaves room, like Anthropic's ceiling does.
     */
    private const REASONING_MAX_OUTPUT_TOKENS = 4000;
    private const STRUCTURED_MAX_OUTPUT_TOKENS = 16000;

    /**
     * Alt text should read the same way twice, so a low temperature is the better default.
     */
    private const TEMPERATURE = 0.3;

    public function __construct(
        private readonly RequestFactory $requestFactory,
        private readonly FeatureToggles $featureToggles,
        private readonly VisionResponseDecoder $decoder,
    ) {}

    public function describeImage(string $imageData, string $mimeType, string $prompt): ImageDescriptionResult
    {
        $start = hrtime(true);
        $model = $this->model();

        $requestBody = [
            'model' => $model,
            'max_completion_tokens' => self::MAX_OUTPUT_TOKENS,
        ];

        // Reasoning models (o1/o3/o4/gpt-5) answer any temperature but their default with HTTP 400.
        if ($this->isReasoningModel($model)) {
            $requestBody['max_completion_tokens'] = self::REASONING_MAX_OUTPUT_TOKENS;
            $requestBody['reasoning_effort'] = 'low';
        } else {
            $requestBody['temperature'] = self::TEMPERATURE;
        }

        $body = $this->decoder->decodeResponse(
            $this->post($requestBody + $this->messages($prompt, $mimeType, $imageData)),
            self::LABEL,
        );
        $choice = $body['choices'][0] ?? [];
        $this->assertCompleteAnswer($choice);

        return new ImageDescriptionResult(
            description: $this->decoder->requireDescription($choice['message']['content'] ?? null, self::LABEL),
            provider: $this->getProviderName(),
            model: $model,
            durationMs: $this->elapsedMsSince($start),
            promptTokens: (int)($body['usage']['prompt_tokens'] ?? 0),
            completionTokens: (int)($body['usage']['completion_tokens'] ?? 0),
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

        $requestBody = [
            'model' => $model,
            'max_completion_tokens' => self::STRUCTURED_MAX_OUTPUT_TOKENS,
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => ['name' => $schemaName, 'strict' => true, 'schema' => $schema],
            ],
        ];
        if (!$this->isReasoningModel($model)) {
            $requestBody['temperature'] = 0;
        }

        $body = $this->decoder->decodeResponse(
            $this->post($requestBody + $this->messages($prompt, $mimeType, $imageData)),
            self::LABEL,
        );
        $choice = $body['choices'][0] ?? [];

        $this->assertCompleteAnswer($choice);

        return new StructuredVisionResult(
            data: $this->decoder->decodeStructuredJson($choice['message']['content'] ?? null, self::LABEL),
            provider: $this->getProviderName(),
            model: $model,
            durationMs: $this->elapsedMsSince($start),
            promptTokens: (int)($body['usage']['prompt_tokens'] ?? 0),
            completionTokens: (int)($body['usage']['completion_tokens'] ?? 0),
        );
    }

    public function isAvailable(): bool
    {
        return $this->featureToggles->vision()->openaiApiKey !== '';
    }

    public function getProviderName(): string
    {
        return 'openai';
    }

    /**
     * @return array{messages: list<array<string, mixed>>}
     */
    private function messages(string $prompt, string $mimeType, string $imageData): array
    {
        return [
            'messages' => [
                [
                    'role' => 'user',
                    'content' => [
                        ['type' => 'text', 'text' => $prompt],
                        [
                            'type' => 'image_url',
                            'image_url' => ['url' => 'data:' . $mimeType . ';base64,' . base64_encode($imageData)],
                        ],
                    ],
                ],
            ],
        ];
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
                    'Authorization' => 'Bearer ' . $settings->openaiApiKey,
                ],
                'timeout' => $settings->timeout,
                // Guzzle throws on 4xx/5xx by default, so the decoder would never see the 429/529 it retries on.
                'http_errors' => false,
            ],
        );
    }

    /**
     * @param array<mixed> $choice
     */
    private function assertCompleteAnswer(array $choice): void
    {
        $this->decoder->assertAnswerComplete(
            ($choice['message']['refusal'] ?? null) !== null,
            ($choice['finish_reason'] ?? null) === 'length',
            self::LABEL,
        );
    }

    private function model(): string
    {
        $model = $this->featureToggles->vision()->openaiModel;

        return $model !== '' ? $model : 'gpt-4o';
    }

    /**
     * o1/o3/o4-* and the gpt-5 family are reasoning models. The Chat Completions API has no capability flag for
     * this, so the model name is matched against OpenAI's current naming pattern; a future family outside it needs
     * this updated.
     */
    private function isReasoningModel(string $model): bool
    {
        return preg_match('/^(o\d|gpt-5)/', $model) === 1;
    }

    private function elapsedMsSince(int|float $startNanoseconds): int
    {
        return (int)round((hrtime(true) - $startNanoseconds) / 1_000_000);
    }
}
