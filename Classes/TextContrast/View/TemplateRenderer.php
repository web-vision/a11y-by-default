<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast\View;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Fluid\Core\Rendering\RenderingContextFactory;
use TYPO3Fluid\Fluid\View\TemplateView;

/**
 * Renders the text contrast templates without a version switch: `StandaloneView` is gone in v14, but the
 * `RenderingContextFactory` with Fluid's own `TemplateView` works on v13 and v14 alike. The templates need no
 * request, all labels arrive translated from the {@see ResultViewModelBuilder}.
 */
#[Autoconfigure(public: true)]
final class TemplateRenderer
{
    private const TEMPLATE_PATH = 'EXT:a11y_by_default/Resources/Private/Templates/TextContrast/';

    public function __construct(
        private readonly RenderingContextFactory $renderingContextFactory,
    ) {}

    /**
     * @param array<string, mixed> $variables
     */
    public function render(string $templateName, array $variables): string
    {
        $renderingContext = $this->renderingContextFactory->create();
        $templatePaths = $renderingContext->getTemplatePaths();
        $templatePaths->setTemplatePathAndFilename(
            GeneralUtility::getFileAbsFileName(self::TEMPLATE_PATH . $templateName . '.html'),
        );

        $view = new TemplateView($renderingContext);
        $view->assignMultiple($variables);

        return (string)$view->render();
    }
}
