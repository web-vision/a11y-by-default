<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FormEngine\Element;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\FormEngine\FormDataValue;
use FGTCLB\A11yByDefault\TextContrast\TextContrastAccess;
use FGTCLB\A11yByDefault\TextContrast\TextContrastLabels;
use FGTCLB\A11yByDefault\TextContrast\TextContrastRepository;
use FGTCLB\A11yByDefault\TextContrast\View\ResultViewModelBuilder;
use FGTCLB\A11yByDefault\TextContrast\View\TemplateRenderer;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Form\AbstractNode;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceFactory;

/**
 * Text contrast result of the file in its metadata form. Unlike the hint box of
 * a reference this is the full view with the preview: here the editor works on
 * the file itself. Empty output makes FormEngine drop the field with its label.
 */
#[Autoconfigure(public: true, shared: false)]
final class TextContrastMetadataElement extends AbstractNode
{
    public function __construct(
        private readonly ResourceFactory $resourceFactory,
        private readonly TextContrastAccess $access,
        private readonly TextContrastRepository $repository,
        private readonly ResultViewModelBuilder $viewModelBuilder,
        private readonly TemplateRenderer $renderer,
        private readonly FeatureToggles $featureToggles,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function render(): array
    {
        $result = $this->initializeResultArray();
        // The view carries its own title; v12 would print the TCA label above it.
        $result['labelHasBeenHandled'] = true;

        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if (($this->data['tableName'] ?? '') !== 'sys_file_metadata' || !$backendUser instanceof BackendUserAuthentication) {
            return $result;
        }

        if (!$this->access->isEnabled()) {
            // The switch is on but the measurement cannot run: say so, once, to those who can fix it.
            if ($this->featureToggles->textContrastConfigured() && $backendUser->isAdmin()) {
                $result['html'] = '<div class="callout callout-warning" role="note"><div class="callout-content"><div class="callout-body">'
                    . htmlspecialchars($GLOBALS['LANG']->sL(TextContrastLabels::FILE . 'textContrast.gdMissing'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '</div></div></div>';
            }

            return $result;
        }

        // A broken file record must not cost the editor the metadata form.
        try {
            $file = $this->file(FormDataValue::firstSelectedUid($this->data['databaseRow']['file'] ?? null));
            if ($file === null || !$this->access->mayView($backendUser, $file)) {
                return $result;
            }

            $result['html'] = $this->renderer->render('TextContrastResult', $this->viewModelBuilder->build(
                $file,
                $this->repository->findByFileUid($file->getUid()),
                $this->access->mayAnalyze($backendUser, $file),
                $GLOBALS['LANG'],
            ));
        } catch (\Throwable $exception) {
            $this->logger?->warning('Text contrast result for sys_file_metadata {uid} could not be rendered: {message}', [
                'uid' => $this->data['databaseRow']['uid'] ?? 0,
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);

            return $result;
        }

        $result['javaScriptModules'][] = JavaScriptModuleInstruction::create('@fgtclb/a11y-by-default/text-contrast.js');
        // Puts the button and error labels into TYPO3.lang for the module.
        $result['additionalInlineLanguageLabelFiles'][] = TextContrastLabels::PATH;

        return $result;
    }

    private function file(int $fileUid): ?File
    {
        if ($fileUid <= 0) {
            return null;
        }
        try {
            $file = $this->resourceFactory->getFileObject($fileUid);
        } catch (\Exception) {
            return null;
        }

        return !$file->isMissing() && !$file->isDeleted() && $this->access->isAnalyzable($file) ? $file : null;
    }
}
