<?php

declare(strict_types=1);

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
})();
