<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Controller;

use FGTCLB\A11yByDefault\AltText\AltTextGenerator;
use FGTCLB\A11yByDefault\AltText\AltTextRequestResolver;
use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Exception\AltTextRequestRejectedException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\JsonResponse;

/**
 * AJAX endpoint of the alt text wizard. Only POST is routed, because every call is billed by the vision provider
 * and a GET would let it fire from a plain link or an image tag.
 */
#[Autoconfigure(public: true)]
final class AiAltTextController
{
    private const ERROR_KEY_PREFIX = 'aiAltText.error.';

    public function __construct(
        private readonly FeatureToggles $featureToggles,
        private readonly AltTextRequestResolver $requestResolver,
        private readonly AltTextGenerator $altTextGenerator,
        private readonly LoggerInterface $logger,
    ) {}

    public function generateAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->featureToggles->aiAltTextEnabled()) {
            return $this->errorResponse('disabled', 404);
        }

        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if (!$backendUser instanceof BackendUserAuthentication) {
            return $this->errorResponse('accessDenied', 403);
        }

        try {
            $resolved = $this->requestResolver->resolve($request->getQueryParams(), $backendUser);
        } catch (AltTextRequestRejectedException $exception) {
            return $this->errorResponse($exception->errorKey, $exception->statusCode);
        }

        try {
            $result = $this->altTextGenerator->generate($resolved->file, $resolved->languageUid, $resolved->pid);
        } catch (\Exception $exception) {
            // The providers embed the raw response of the third party in their exception messages. That makes them
            // useful in a log and wrong in a backend notification: it shows editors the internals of another
            // system. The code is enough for support to find the log entry.
            $this->logger->error('Alt text generation failed.', [
                'recordTable' => $resolved->table,
                'recordUid' => $resolved->recordUid,
                'fileUid' => $resolved->file->getUid(),
                'pid' => $resolved->pid,
                'languageUid' => $resolved->languageUid,
                'exception' => $exception,
            ]);

            return $this->errorResponse('generationFailed', 500, (int)$exception->getCode());
        }

        return new JsonResponse([
            'success' => true,
            'altText' => $result->description,
            'provider' => $result->provider,
            'model' => $result->model,
        ]);
    }

    /**
     * The label key travels, not a text: the JavaScript module resolves it into the language of the backend user.
     */
    private function errorResponse(string $errorKey, int $statusCode, ?int $errorCode = null): JsonResponse
    {
        $payload = ['success' => false, 'errorKey' => self::ERROR_KEY_PREFIX . $errorKey];
        if ($errorCode !== null) {
            $payload['errorCode'] = $errorCode;
        }

        return new JsonResponse($payload, $statusCode);
    }
}
