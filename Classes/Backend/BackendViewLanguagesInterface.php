<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend;

use Psr\Http\Message\ServerRequestInterface;

/**
 * The languages the current backend view shows, be it the page module or the accessibility module.
 */
interface BackendViewLanguagesInterface
{
    /**
     * @return list<int>|null null for every language of the page, also in views without a language selection
     */
    public function visible(ServerRequestInterface $request): ?array;
}
