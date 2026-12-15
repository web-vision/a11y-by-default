<?php

declare(strict_types=1);

use FGTCLB\A11yByDefault\FormEngine\Container\ContentElementFindingsResolver;
use FGTCLB\A11yByDefault\FormEngine\Element\ReferenceHintsElement;
use FGTCLB\A11yByDefault\FormEngine\Element\TextContrastMetadataElement;
use FGTCLB\A11yByDefault\FormEngine\FieldWizard\AiAltTextWizard;
use FGTCLB\A11yByDefault\Frontend\ContentElementMarkers;
use FGTCLB\A11yByDefault\Frontend\ScanSignature;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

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

    // >>> a11y_by_default: severity colours
    // The orange of the severity "serious" is used by the module, the page module summary and the edit forms,
    // so the stylesheet is loaded in the whole backend (Feature #100232, TYPO3 12.3+).
    $GLOBALS['TYPO3_CONF_VARS']['BE']['stylesheets']['a11y_by_default']
        = 'EXT:a11y_by_default/Resources/Public/Css/severity.css';
    // <<< a11y_by_default: severity colours

    // >>> a11y_by_default: text contrast
    // Registered unconditionally and harmless: the node is only reached through the column the TCA override adds
    // while the switch is on.
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1748000003] = [
        'nodeName' => 'a11yByDefaultTextContrast',
        'priority' => 40,
        'class' => TextContrastMetadataElement::class,
    ];
    // <<< a11y_by_default: text contrast

    // >>> a11y_by_default: content element markers of the page scan
    // The signature is checked by the middleware; as part of the cHash it would turn the scan into a page not found.
    $GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['excludedParameters'][] = ScanSignature::PARAMETER;
    // Global, as "tt_content" is: every content element of every site passes this stdWrap, whatever renders it.
    ExtensionManagementUtility::addTypoScriptSetup(
        'tt_content.stdWrap.' . ContentElementMarkers::TYPOSCRIPT_PROPERTY . ' = 1'
    );
    // <<< a11y_by_default: content element markers of the page scan
})();
