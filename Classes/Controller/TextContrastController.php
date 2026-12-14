<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Controller;

use FGTCLB\A11yByDefault\Backend\A11yModuleAccess;
use FGTCLB\A11yByDefault\TextContrast\TextContrastAccess;
use FGTCLB\A11yByDefault\TextContrast\TextContrastAnalyzer;
use FGTCLB\A11yByDefault\TextContrast\TextContrastLabels;
use FGTCLB\A11yByDefault\TextContrast\TextContrastRepository;
use FGTCLB\A11yByDefault\TextContrast\View\ResultViewModelBuilder;
use FGTCLB\A11yByDefault\TextContrast\View\TemplateRenderer;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceFactory;

/**
 * AJAX endpoints behind every entry point of the text contrast check. They
 * always take a file UID; a reference is resolved by the form element, never
 * here. Backend AJAX routes are open to every authenticated backend user, so
 * the checks below are the only barrier.
 *
 * Order of the checks: feature disabled (404), module access (403), invalid request,
 * file not found, access, not an image. A missing file answers like a forbidden one, or any
 * editor could probe which file UIDs exist outside their file mounts. The
 * file type comes after access so it is only revealed to users who may see
 * the file.
 *
 * Errors carry a translated message: the file list does not load
 * the label file of the text contrast check into TYPO3.lang, so the JS cannot translate the key there.
 */
#[Autoconfigure(public: true)]
final class TextContrastController
{
    private const VIEWS = ['full' => 'TextContrastResult', 'row' => 'TextContrastHintRow'];

    public function __construct(
        private readonly ResourceFactory $resourceFactory,
        private readonly TextContrastAccess $access,
        private readonly A11yModuleAccess $moduleAccess,
        private readonly TextContrastAnalyzer $analyzer,
        private readonly TextContrastRepository $repository,
        private readonly ResultViewModelBuilder $viewModelBuilder,
        private readonly TemplateRenderer $renderer,
        private readonly LanguageServiceFactory $languageServiceFactory,
        private readonly LoggerInterface $logger,
    ) {}

    public function showAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->handle($request->getQueryParams(), false);
    }

    /**
     * POST-only because every call bills the vision API; parameters may arrive
     * in the body or the query, as the JS module sends either.
     */
    public function analyzeAction(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();

        return $this->handle(array_merge($request->getQueryParams(), is_array($body) ? $body : []), true);
    }

    /**
     * @param array<mixed> $parameters
     */
    private function handle(array $parameters, bool $analyze): ResponseInterface
    {
        // Always routed, but answers like a missing route while the feature is off or GD is missing.
        if (!$this->access->isEnabled()) {
            return $this->error('disabled', 404);
        }

        $backendUser = $this->backendUser();
        if ($backendUser === null || !$this->moduleAccess->isGranted($backendUser)) {
            return $this->error('accessDenied', 403);
        }

        $fileUid = $this->positiveInt($parameters['fileUid'] ?? null);
        $view = $parameters['view'] ?? 'full';
        if ($fileUid === null || !is_string($view) || !isset(self::VIEWS[$view])) {
            return $this->error('invalidRequest', 400);
        }

        $file = $this->findFile($fileUid);
        if ($file === null) {
            return $this->error('accessDenied', 403);
        }

        $mayAnalyze = $this->access->mayAnalyze($backendUser, $file);
        if ($analyze ? !$mayAnalyze : !$this->access->mayView($backendUser, $file)) {
            return $this->error('accessDenied', 403);
        }

        if (!$this->access->isAnalyzable($file)) {
            return $this->error('notAnImage', 400);
        }

        if ($analyze) {
            try {
                $analysis = $this->analyzer->analyze($file);
            } catch (\Throwable $e) {
                // The providers embed the third party's raw response in their
                // exception messages: right for a log, wrong for an editor's
                // screen (internals, request IDs, organisation data).
                $this->logger->error('Text contrast analysis failed.', [
                    'fileUid' => $fileUid,
                    'exception' => $e,
                ]);

                return $this->error('analysisFailed', 502);
            }
        } else {
            $analysis = $this->repository->findByFileUid($fileUid);
        }

        $languageService = $this->languageServiceFactory->createFromUserPreferences($backendUser);
        $model = $view === 'full'
            ? $this->viewModelBuilder->build($file, $analysis, $mayAnalyze, $languageService)
            : $this->viewModelBuilder->buildRow($file, $analysis, $mayAnalyze, $languageService);

        return new JsonResponse([
            'html' => $this->renderer->render(self::VIEWS[$view], $model),
            'severity' => $model['severity'],
        ]);
    }

    private function findFile(int $fileUid): ?File
    {
        try {
            $file = $this->resourceFactory->getFileObject($fileUid);
        } catch (\Exception $e) {
            $this->logger->warning('Text contrast check could not resolve the file.', [
                'fileUid' => $fileUid,
                'exception' => $e,
            ]);

            return null;
        }

        return $file->isDeleted() ? null : $file;
    }

    private function positiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && ctype_digit($value) && (int)$value > 0) {
            return (int)$value;
        }

        return null;
    }

    private function backendUser(): ?BackendUserAuthentication
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;

        return $backendUser instanceof BackendUserAuthentication ? $backendUser : null;
    }

    private function error(string $key, int $status): JsonResponse
    {
        $languageService = $this->languageServiceFactory->createFromUserPreferences($this->backendUser());

        return new JsonResponse([
            'error' => $key,
            'message' => $languageService->sL(TextContrastLabels::FILE . 'textContrast.error.' . $key),
        ], $status);
    }
}
