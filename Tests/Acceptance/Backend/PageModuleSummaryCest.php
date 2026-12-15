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
 * The summary the extension adds above the page module.
 */
final class PageModuleSummaryCest
{
    private const PAGE_WITH_CONTENT = 2;
    private const IMAGE_FINDINGS_READY = 'return document.querySelector("[data-a11y-image-findings]")?.getAttribute("aria-busy") === "false";';
    // The image element of the fixture page (uid 2) carries the image without alternative text.
    private const ELEMENT_HINT = '#element-tt_content-2 [data-a11y-element-hint]';

    public function adminSeesTheSummaryAboveThePageModule(BackendTester $I): void
    {
        $I->useExistingSession('admin');
        $I->openModule('web_layout', self::PAGE_WITH_CONTENT, '[data-a11y-summary]');

        // The scan fills the status once it has run against the rendered page.
        $I->waitForJS(
            'return document.querySelector("[data-a11y-summary-status]").textContent.trim() !== "";',
            90,
        );
        $I->seeElement('[data-a11y-summary] a[href*="a11y-by-default"]');
    }

    #[Group('axe')]
    public function summaryHasNoAccessibilityViolations(BackendTester $I): void
    {
        $I->useExistingSession('admin');
        $I->openModule('web_layout', self::PAGE_WITH_CONTENT, '[data-a11y-summary]');
        $I->waitForJS(
            'return document.querySelector("[data-a11y-summary-status]").textContent.trim() !== "";',
            90,
        );

        $I->runAxe('[data-a11y-summary]');
    }

    public function adminSeesTheImageFindingsOfThePage(BackendTester $I): void
    {
        $I->useExistingSession('admin');
        $I->openModule('web_layout', self::PAGE_WITH_CONTENT, '[data-a11y-summary]');
        $I->waitForJS(
            'return document.querySelector("[data-a11y-image-findings]")?.getAttribute("aria-busy") === "false";',
            90,
        );
        $I->click('[data-a11y-summary-toggle]');
        // The image of the fixture page has no alternative text.
        $I->seeElement('[data-a11y-image-findings] li');
        $I->see('Findings for editors', '[data-a11y-image-findings] h2');
    }

    #[Group('axe')]
    public function imageFindingsHaveNoAccessibilityViolations(BackendTester $I): void
    {
        $I->useExistingSession('admin');
        $I->openModule('web_layout', self::PAGE_WITH_CONTENT, '[data-a11y-summary]');
        $I->waitForJS(
            'return document.querySelector("[data-a11y-image-findings]")?.getAttribute("aria-busy") === "false";',
            90,
        );
        $I->click('[data-a11y-summary-toggle]');

        $I->runAxe('[data-a11y-summary]');
    }

    public function adminCanCheckTheImageDataAgain(BackendTester $I): void
    {
        $I->useExistingSession('admin');
        $I->openModule('web_layout', self::PAGE_WITH_CONTENT, '[data-a11y-summary]');
        $I->waitForJS(self::IMAGE_FINDINGS_READY, 90);
        $I->click('[data-a11y-summary-toggle]');
        $I->seeElement('[data-a11y-image-findings-recheck]');
        $I->see('Check again', '[data-a11y-image-findings-recheck]');
        // The live region is in the page before the button speaks.
        $I->seeElementInDOM('[data-a11y-image-findings-live][role="status"]');

        $I->click('[data-a11y-image-findings-recheck]');

        // The result is announced once the data has been fetched again; the list is still there afterwards.
        $I->waitForJS(
            'return document.querySelector("[data-a11y-image-findings-live]")?.textContent.trim() !== "";',
            90,
        );
        $I->waitForJS(self::IMAGE_FINDINGS_READY, 90);
        $I->seeElement('[data-a11y-image-findings] li');
        $I->see('Check again', '[data-a11y-image-findings-recheck]');
        $I->seeElement('[data-a11y-image-findings-recheck][aria-disabled="false"]');
        // The focus has stayed on the button.
        $I->waitForJS('return document.activeElement?.hasAttribute("data-a11y-image-findings-recheck") === true;', 5);
    }

    public function contentElementWithFindingsShowsACollapsedNotice(BackendTester $I): void
    {
        $I->useExistingSession('admin');
        $I->openModule('web_layout', self::PAGE_WITH_CONTENT, '[data-a11y-summary]');
        $I->waitForJS(self::IMAGE_FINDINGS_READY, 90);
        // The image element of the fixture has an image without alternative text.
        $I->waitForElement(self::ELEMENT_HINT, 30);
        $I->seeElement(self::ELEMENT_HINT . ' button[aria-expanded="false"]');
        $I->dontSeeElement('#element-tt_content-1 [data-a11y-element-hint]');
        $I->see('accessibility finding', self::ELEMENT_HINT);
        $I->dontSeeElement(self::ELEMENT_HINT . ' ul li');

        $I->click(self::ELEMENT_HINT . ' button');

        $I->seeElement(self::ELEMENT_HINT . ' button[aria-expanded="true"]');
        $I->seeElement(self::ELEMENT_HINT . ' ul li');
    }

    #[Group('axe')]
    public function noticeAtTheContentElementHasNoAccessibilityViolations(BackendTester $I): void
    {
        $I->useExistingSession('admin');
        $I->openModule('web_layout', self::PAGE_WITH_CONTENT, '[data-a11y-summary]');
        $I->waitForJS(self::IMAGE_FINDINGS_READY, 90);
        $I->waitForElement(self::ELEMENT_HINT, 30);
        $I->click(self::ELEMENT_HINT . ' button');

        $I->runAxe(self::ELEMENT_HINT);
    }

    public function editorWithoutModuleSeesNoNoticeAtTheContentElement(BackendTester $I): void
    {
        $I->useExistingSession('editorWithoutModule');
        $I->openModule('web_layout', self::PAGE_WITH_CONTENT, '#element-tt_content-2');
        $I->dontSeeElement('[data-a11y-element-hint]');
    }

    public function editorWithModuleSeesTheSummary(BackendTester $I): void
    {
        $I->useExistingSession('editorWithModule');
        $I->openModule('web_layout', self::PAGE_WITH_CONTENT, '[data-a11y-summary]');
        $I->seeElement('[data-a11y-summary] a[href*="a11y-by-default"]');
    }

    public function editorWithoutModuleSeesNoSummary(BackendTester $I): void
    {
        $I->useExistingSession('editorWithoutModule');
        // The page module has loaded once its content area is there.
        $I->openModule('web_layout', self::PAGE_WITH_CONTENT, '.module-body');
        $I->dontSeeElement('[data-a11y-summary]');
        $I->dontSeeElement('#a11y-page-summary-app');
    }
}
