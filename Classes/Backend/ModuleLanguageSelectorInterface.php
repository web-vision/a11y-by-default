<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * The language selection of the accessibility module, built the way the core modules do it: TYPO3 13.4 keeps the
 * selection in the module data and shows a menu of the doc header, TYPO3 14 resolves it into the page context
 * and shows the language selector of the doc header, hence one implementation per major version.
 */
interface ModuleLanguageSelectorInterface
{
    /**
     * Offers the default language and every language the page is translated to that is enabled in the site and
     * accessible for the backend user. A stored or requested language outside of these is the default language.
     */
    public function resolve(ServerRequestInterface $request, int $pageId): ModuleLanguageSelection;

    /**
     * The module for a page, opened in the given language, e.g. for a link that leads from the findings of one
     * language into the module. {@see resolve()} still validates the language when the module is opened.
     */
    public function moduleUri(int $pageId, int $languageId): UriInterface;

    public function addToDocHeader(
        ModuleTemplate $moduleTemplate,
        ModuleLanguageSelection $selection,
        int $pageId,
        LanguageService $languageService,
    ): void;
}
