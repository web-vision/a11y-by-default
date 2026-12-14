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

final class OpenAiProvider implements VisionProviderInterface, StructuredOutputProviderInterface
{
    private const LABEL = 'OpenAI';
    private const ENDPOINT = 'https://api.openai.com/v1/chat/completions';

    /**
     * A runaway-cost guard, not a length control: the prompt asks for roughly 150 characters. Goes into
     * `max_completion_tokens`, because `max_tokens` is deprecated and rejected by the o-series models.
     */
    private const MAX_OUTPUT_TOKENS = 300;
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
        if (!$this->isReasoningModel($model)) {
            $requestBody['temperature'] = self::TEMPERATURE;
        }

        $body = $this->decoder->decodeResponse(
            $this->post($requestBody + $this->messages($prompt, $mimeType, $imageData)),
            self::LABEL,
        );

        return new ImageDescriptionResult(
            description: $this->decoder->requireDescription($body['choices'][0]['message']['content'] ?? null, self::LABEL),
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

        if (($choice['message']['refusal'] ?? null) !== null) {
            throw new VisionRefusedException('OpenAI API refused to answer.', 1797253382);
        }
        if (($choice['finish_reason'] ?? null) === 'length') {
            throw new VisionAnswerTruncatedException('OpenAI API answer was cut off at the token limit.', 1797253383);
        }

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
            ],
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
