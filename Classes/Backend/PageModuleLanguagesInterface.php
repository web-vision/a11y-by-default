<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend;

use Psr\Http\Message\ServerRequestInterface;

/**
 * The languages whose content the page module currently shows, so the summary above it covers exactly those.
 * Content in "all languages" (-1) is shown in every view and is therefore never listed.
 *
 * TYPO3 13.4 keeps the selection in the module data of the page module, TYPO3 14 resolves it into a page context
 * of the request, hence one implementation per major version.
 */
interface PageModuleLanguagesInterface
{
    /**
     * Must be called after the page module has settled its module data, which it has by the time
     * ModifyPageLayoutContentEvent is dispatched.
     *
     * @return list<int>|null null for every language of the page, also outside the page module
     */
    public function visible(ServerRequestInterface $request): ?array;

    /**
     * The languages the language comparison view draws a column for, in the order of the columns. The page module
     * draws the column of the default language also for a backend user without access to that language, so the
     * caller checks the language access itself.
     *
     * Must be called after the page module has settled its module data, like {@see self::visible()}.
     *
     * @return list<int>|null null when the page module shows another view, also outside the page module
     */
    public function comparisonColumns(ServerRequestInterface $request): ?array;

    /**
     * The level of the heading the page module puts into the header of a language column: the language title in
     * TYPO3 13.4, the page title in TYPO3 14. What is added to the header continues one level below.
     *
     * @return int<1, 5>
     */
    public function comparisonColumnHeadingLevel(): int;
}
