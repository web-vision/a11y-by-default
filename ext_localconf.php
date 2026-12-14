<?php

declare(strict_types=1);

use FGTCLB\A11yByDefault\FormEngine\Container\ContentElementFindingsResolver;
use FGTCLB\A11yByDefault\FormEngine\Element\ReferenceHintsElement;
use FGTCLB\A11yByDefault\FormEngine\FieldWizard\AiAltTextWizard;

defined('TYPO3') or die();

(static function (): void {
    // >>> a11y_by_default: AI alt text
    // Registered unconditionally and harmless: the node is only reached through the field wizard, which the TCA
    // override adds while the feature is on.
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1748000001] = [
        'nodeName' => 'a11yByDefaultAiAltTextWizard',
        'priority' => 40,
        'class' => AiAltTextWizard::class,
    ];
    // <<< a11y_by_default: AI alt text

    // >>> a11y_by_default: findings in the edit forms
    // The hint box above the fields of an image reference.
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1797400001] = [
        'nodeName' => 'a11yByDefaultHints',
        'priority' => 40,
        'class' => ReferenceHintsElement::class,
    ];
    // The findings box above the tabs of a content element. The resolver hands out subclasses of the core
    // containers and returns the core container for users without access to the accessibility module. Two
    // resolvers with the same priority make every form fail, so the priority is this extension's own.
    foreach (['tabsContainer' => 1797400002, 'noTabsContainer' => 1797400003] as $nodeName => $registryKey) {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeResolver'][$registryKey] = [
            'nodeName' => $nodeName,
            'priority' => 37,
            'class' => ContentElementFindingsResolver::class,
        ];
    }
    // <<< a11y_by_default: findings in the edit forms
})();
