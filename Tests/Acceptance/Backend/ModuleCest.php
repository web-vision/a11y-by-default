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

    /**
     * Violations of the existing module UI, found when the suite was added. They are to be
     * fixed (not tolerated) in the accessibility pass over the existing UI.
     *
     * @var array<string, string>
     */
    private const KNOWN_VIOLATIONS = [
        // The module content (docheader, callouts, h1, engine select, tabs, filters) is not
        // inside a landmark such as <main>. moderate, selectors: .module-docheader,
        // .callout-notice, h1, #a11y-app > .callout-info, div[aria-label="Scanning engine:"],
        // ul, .flex-wrap.
        'region' => 'module content is not contained by a landmark',
    ];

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
     * Example of the axe-core step on an own surface. The allow-list is what the
     * existing UI still violates; the accessibility work on that UI removes the
     * entries, until the step runs without any (plan 4.7).
     */
    #[Group('axe')]
    public function moduleHasNoAccessibilityViolations(BackendTester $I): void
    {
        $I->useExistingSession('admin');
        $I->openModule('web_a11y_by_default', self::PAGE_WITH_CONTENT, '#a11y-app');
        $this->waitForFinishedScan($I, 1);

        $I->runAxe('body', self::KNOWN_VIOLATIONS);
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
