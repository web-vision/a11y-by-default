<?php

declare(strict_types=1);

namespace WebVision\A11yByDefault\Event\ViewHelpers;

use TYPO3Fluid\Fluid\Core\Variables\VariableProviderInterface;
use WebVision\A11yByDefault\ViewHelpers\InjectVariablesViewHelper;

/**
 * Dispatched by {@see InjectVariablesViewHelper} for every place it marks in a
 * template. Listeners add variables either for the children of that place only
 * (local) or for the rest of the template (global). Built like its counterpart
 * in web-vision/deepl-base, but a class of its own: a listener to the event of
 * web-vision/deepl-base does not receive this one.
 */
final class ModifyInjectVariablesViewHelperEvent
{
    public function __construct(
        private readonly string $identifier,
        private readonly VariableProviderInterface $globalVariableProvider,
        private readonly VariableProviderInterface $localVariableProvider,
    ) {}

    /**
     * The name of the place, given by the template.
     */
    public function getIdentifier(): string
    {
        return $this->identifier;
    }

    /**
     * Variables of the whole template, available after the place as well.
     */
    public function getGlobalVariableProvider(): VariableProviderInterface
    {
        return $this->globalVariableProvider;
    }

    /**
     * Variables only for the children of the place.
     */
    public function getLocalVariableProvider(): VariableProviderInterface
    {
        return $this->localVariableProvider;
    }
}
