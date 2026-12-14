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

final class OllamaProvider implements VisionProviderInterface, StructuredOutputProviderInterface
{
    private const LABEL = 'Ollama';
    private const MAX_OUTPUT_TOKENS = 300;
    private const STRUCTURED_MAX_OUTPUT_TOKENS = 16000;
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

        $body = $this->decoder->decodeResponse(
            $this->post([
                'model' => $model,
                'stream' => false,
                'options' => [
                    'temperature' => self::TEMPERATURE,
                    'num_predict' => self::MAX_OUTPUT_TOKENS,
                ],
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => $prompt,
                        'images' => [base64_encode($imageData)],
                    ],
                ],
            ]),
            self::LABEL,
        );
        $this->assertCompleteAnswer($body);

        return new ImageDescriptionResult(
            description: $this->decoder->requireDescription($body['message']['content'] ?? null, self::LABEL),
            provider: $this->getProviderName(),
            model: $model,
            durationMs: $this->elapsedMsSince($start),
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
                'stream' => false,
                'format' => $schema,
                'options' => [
                    'temperature' => 0,
                    'num_predict' => self::STRUCTURED_MAX_OUTPUT_TOKENS,
                ],
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => $prompt,
                        'images' => [base64_encode($imageData)],
                    ],
                ],
            ]),
            self::LABEL,
        );

        $this->assertCompleteAnswer($body);

        return new StructuredVisionResult(
            data: $this->decoder->decodeStructuredJson($body['message']['content'] ?? null, self::LABEL),
            provider: $this->getProviderName(),
            model: $model,
            durationMs: $this->elapsedMsSince($start),
            promptTokens: (int)($body['prompt_eval_count'] ?? 0),
            completionTokens: (int)($body['eval_count'] ?? 0),
        );
    }

    public function isAvailable(): bool
    {
        return $this->endpoint() !== '';
    }

    public function getProviderName(): string
    {
        return 'ollama';
    }

    /**
     * @param array<string, mixed> $requestBody
     */
    private function post(array $requestBody): ResponseInterface
    {
        return $this->requestFactory->request(
            $this->endpoint() . '/api/chat',
            'POST',
            [
                'json' => $requestBody,
                'headers' => ['Content-Type' => 'application/json'],
                'timeout' => $this->featureToggles->vision()->timeout,
                // Guzzle throws on 4xx/5xx by default, so the decoder would never see the 429/529 it retries on.
                'http_errors' => false,
            ],
        );
    }

    /**
     * @param array<mixed> $body
     */
    private function assertCompleteAnswer(array $body): void
    {
        $this->decoder->assertAnswerComplete(false, ($body['done_reason'] ?? null) === 'length', self::LABEL);
    }

    private function endpoint(): string
    {
        return rtrim($this->featureToggles->vision()->ollamaEndpoint, '/');
    }

    private function model(): string
    {
        $model = $this->featureToggles->vision()->ollamaModel;

        return $model !== '' ? $model : 'qwen2.5vl:7b';
    }

    private function elapsedMsSince(int|float $startNanoseconds): int
    {
        return (int)round((hrtime(true) - $startNanoseconds) / 1_000_000);
    }
}
