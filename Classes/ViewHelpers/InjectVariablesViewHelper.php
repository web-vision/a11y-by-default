<?php

declare(strict_types=1);

namespace WebVision\A11yByDefault\ViewHelpers;

use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3Fluid\Fluid\Core\Rendering\RenderingContextInterface;
use TYPO3Fluid\Fluid\Core\Variables\ScopedVariableProvider;
use TYPO3Fluid\Fluid\Core\Variables\StandardVariableProvider;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;
use WebVision\A11yByDefault\Event\ViewHelpers\ModifyInjectVariablesViewHelperEvent;
use WebVision\A11yByDefault\Exception\InvalidInjectionPlaceException;

/**
 * Marks a named place in a template other extensions can add to: it dispatches
 * {@see ModifyInjectVariablesViewHelperEvent} and renders its children with the
 * variables listeners set. Built like its counterpart in web-vision/deepl-base,
 * but a class of its own, dispatching an event of its own.
 *
 * ```html
 * <a11y:injectVariables identifier="pageLayoutSummary">
 *     <f:for each="{summaryPartials}" as="partial"><f:render partial="{partial}" arguments="{_all}"/></f:for>
 * </a11y:injectVariables>
 * ```
 */
final class InjectVariablesViewHelper extends AbstractViewHelper
{
    /**
     * @var bool
     */
    protected $escapeOutput = false;

    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('identifier', 'string', 'Unique name of the place', true);
    }

    public function render(): string
    {
        $identifier = (string)($this->arguments['identifier'] ?? '');
        if ($identifier === '') {
            throw new InvalidInjectionPlaceException(
                'InjectVariablesViewHelper argument "identifier" must be a non-empty string.',
                1797189210,
            );
        }

        // Nullable since Fluid 5 (TYPO3 14); Fluid always sets it before render().
        $renderingContext = $this->renderingContext;
        if (!$renderingContext instanceof RenderingContextInterface) {
            throw new \LogicException('InjectVariablesViewHelper rendered without a rendering context.', 1797189212);
        }
        $event = new ModifyInjectVariablesViewHelperEvent(
            $identifier,
            $renderingContext->getVariableProvider(),
            new StandardVariableProvider(),
        );
        $this->eventDispatcher->dispatch($event);
        $globalVariableProvider = $event->getGlobalVariableProvider();
        $renderingContext->setVariableProvider(
            new ScopedVariableProvider($globalVariableProvider, $event->getLocalVariableProvider()),
        );
        $content = (string)$this->renderChildren();
        // Local variables end with the place; global ones a listener set stay.
        $renderingContext->setVariableProvider($globalVariableProvider);

        return $content;
    }
}
