<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FormEngine\Element;

use FGTCLB\A11yByDefault\Backend\A11yModuleAccess;
use FGTCLB\A11yByDefault\FormEngine\FormDataValue;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\ReferenceHintsBuilder;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Form\AbstractNode;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;

/**
 * Accessibility findings of one image reference, shown above its fields. Empty output on purpose when there is
 * nothing to fix or the user has no access to the accessibility module: FormEngine then drops the field including
 * its label, so the form looks as without this extension.
 *
 * FormEngine creates a node per field and sets its data, so the service must not be shared.
 */
#[Autoconfigure(public: true, shared: false)]
final class ReferenceHintsElement extends AbstractNode
{
    public function __construct(
        private readonly ReferenceHintsBuilder $builder,
        private readonly A11yModuleAccess $moduleAccess,
        private readonly BackendViewFactory $viewFactory,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function render(): array
    {
        $result = $this->initializeResultArray();
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        $request = $this->data['request'] ?? null;
        $referenceUid = $this->data['databaseRow']['uid'] ?? 0;
        // A new reference has a NEW... id and nothing saved that could be checked; the required alt text field
        // covers it until the first save.
        if (($this->data['tableName'] ?? '') !== 'sys_file_reference'
            || !$backendUser instanceof BackendUserAuthentication
            || !$this->moduleAccess->isGranted($backendUser)
            || !$request instanceof ServerRequestInterface
            || (!is_int($referenceUid) && !ctype_digit((string)$referenceUid))
        ) {
            return $result;
        }

        // A hint must never cost the editor the form.
        try {
            $hints = $this->builder->build(
                (int)$referenceUid,
                FormDataValue::firstSelectedUid($this->data['databaseRow']['sys_language_uid'] ?? 0),
                (int)($this->data['effectivePid'] ?? 0),
                $GLOBALS['LANG'],
            );
            if ($hints !== null) {
                $view = $this->viewFactory->create($request, ['fgtclb/a11y-by-default']);
                $view->assignMultiple($hints);
                $result['html'] = $view->render('FormEngine/ReferenceHints');
            }
        } catch (\Throwable $exception) {
            $this->logger?->warning('Accessibility hints for sys_file_reference {uid} could not be rendered: {message}', [
                'uid' => $referenceUid,
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);
        }
        // The callout has a title of its own; the TCA label would be printed above it.
        $result['labelHasBeenHandled'] = true;

        return $result;
    }
}
