<?php

declare(strict_types=1);

/*
 * This file is part of the TYPO3 extension "a11y_by_default".
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace FGTCLB\A11yByDefault\Tests\Acceptance\Support\Helper;

use Codeception\Module;
use Codeception\Module\WebDriver;

/**
 * Opens a backend module for a page the way an editor does, through the module
 * menu of the backend scaffold, which works the same in TYPO3 13 and 14 and
 * needs no request token.
 */
final class BackendNavigation extends Module
{
    /**
     * Open the module for the page and switch into the module frame, so the
     * following steps and runAxe() act on the module content.
     *
     * @param string $parameters further request parameters as a query string, e.g. the view of the page module
     */
    public function openModule(string $moduleIdentifier, int $pageId, string $waitForSelector = 'body', string $parameters = ''): void
    {
        $webDriver = $this->getWebDriver();
        $webDriver->switchToIFrame();
        $webDriver->executeJS(
            'TYPO3.ModuleMenu.App.showModule(arguments[0], arguments[1]);',
            [$moduleIdentifier, 'id=' . $pageId . ($parameters !== '' ? '&' . $parameters : '')],
        );
        $webDriver->waitForElement('iframe[name="list_frame"]', 30);
        $webDriver->switchToIFrame('list_frame');
        $webDriver->waitForElement($waitForSelector, 60);
    }

    /**
     * Leave the module frame again.
     */
    public function switchToBackendScaffold(): void
    {
        $this->getWebDriver()->switchToIFrame();
    }

    private function getWebDriver(): WebDriver
    {
        $webDriver = $this->getModule('WebDriver');
        if (!$webDriver instanceof WebDriver) {
            throw new \RuntimeException('The module WebDriver is required.', 1797252405);
        }

        return $webDriver;
    }
}
