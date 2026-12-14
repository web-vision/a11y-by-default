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
}
