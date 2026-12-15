<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend\PageContent;

/**
 * The notice the accessibility module shows instead of the scan, optionally with a link to the page in the module
 * that has the content.
 */
final readonly class ModuleNotice
{
    /**
     * @param string $label the LLL reference of the text
     * @param list<string> $arguments the values of the placeholders in the text
     */
    public function __construct(
        public string $label,
        public array $arguments = [],
        public string $targetUri = '',
        public string $targetTitle = '',
    ) {}
}
