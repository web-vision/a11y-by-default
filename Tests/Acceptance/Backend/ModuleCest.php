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

namespace FGTCLB\A11yByDefault\Tests\Acceptance\Backend;

use Codeception\Attribute\Group;
use FGTCLB\A11yByDefault\Tests\Acceptance\Support\BackendTester;

/**
 * The backend module "Accessibility".
 */
final class ModuleCest
{
    private const PAGE_WITH_CONTENT = 2;
    private const PAGE_WITH_A_WIDE_LAYOUT = 7;

    public function adminOpensTheModuleAndRunsAScan(BackendTester $I): void
    {
        $I->useExistingSession('admin');
        $I->openModule('web_a11y_by_default', self::PAGE_WITH_CONTENT, '#a11y-app');

        // The module scans on load.
        $this->waitForFinishedScan($I, 1);
        $I->dontSeeElement('#a11y-results typo3-backend-progress-bar');
        $I->dontSeeElement('#a11y-results .callout-danger');

        // And it scans again on request.
        $I->click('#a11y-scan-button');
        $this->waitForFinishedScan($I, 2);
        $I->dontSeeElement('#a11y-results typo3-backend-progress-bar');
        $I->dontSeeElement('#a11y-results .callout-danger');
    }

    /**
     * The page is laid out at a desktop width, as visitors see it: the text of the page lacks contrast from a width of
     * 1000 pixels on only.
     */
    public function scanSeesThePageAtADesktopWidth(BackendTester $I): void
    {
        $I->useExistingSession('admin');
        $I->openModule('web_a11y_by_default', self::PAGE_WITH_A_WIDE_LAYOUT, '#a11y-app');
        $this->waitForFinishedScan($I, 1);

        $I->seeElementInDOM('section[aria-labelledby="a11y-violations-heading"] a[href*="/color-contrast"]');
    }

    /**
     * axe-core on the whole module page, without an allow-list (plan 4.7). Only the
     * docheader belongs to the core and is excluded; the whole body stays in scope so that the landmark rules
     * (region) can fail.
     */
    #[Group('axe')]
    public function moduleHasNoAccessibilityViolations(BackendTester $I): void
    {
        $I->useExistingSession('admin');
        $I->openModule('web_a11y_by_default', self::PAGE_WITH_CONTENT, '#a11y-app');
        $this->waitForFinishedScan($I, 1);

        $I->runAxe('body', exclude: ['.module-docheader']);
    }

    /**
     * The scan button is enabled before the module script has started the first scan, so it cannot tell whether a
     * scan has finished. The module marks the state and the number of the run on its root element instead.
     */
    private function waitForFinishedScan(BackendTester $I, int $run): void
    {
        $I->waitForJS(
            'const app = document.getElementById("a11y-app");'
            . 'return app !== null && app.dataset.scanState === "done" && app.dataset.scanRun === "' . $run . '";',
            90
        );
    }
}
