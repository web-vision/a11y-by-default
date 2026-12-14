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
 * The summaries in the language columns of the language comparison view. Only a rendered page module shows
 * whether the summaries find the column headers TYPO3 draws.
 */
final class PageModuleComparisonViewCest
{
    // The default language has an image without alternative text, the German translation a text only.
    private const TRANSLATED_PAGE = 5;
    // TYPO3 13.4 reads "function" and "language", TYPO3 14 "viewMode" and "languages"; each ignores the other's.
    private const COMPARISON_VIEW = 'function=2&language=1&viewMode=2&languages[0]=0&languages[1]=1';
    private const COLUMNS_VIEW = 'function=1&language=0&viewMode=1&languages[0]=0';
    private const COLUMN_DEFAULT = '.t3-page-column-lang-name[data-language-uid="0"]';
    private const COLUMN_GERMAN = '.t3-page-column-lang-name[data-language-uid="1"]';
    private const LISTS_READY = 'return [...document.querySelectorAll("[data-a11y-image-findings]")].length === 2'
        . ' && [...document.querySelectorAll("[data-a11y-image-findings]")].every((list) => list.getAttribute("aria-busy") === "false");';

    /**
     * The page module remembers its view per backend user, so it is set back for the tests that follow.
     */
    public function _after(BackendTester $I): void
    {
        $I->switchToBackendScaffold();
        $I->openModule('web_layout', self::TRANSLATED_PAGE, '.module-body', self::COLUMNS_VIEW);
        $I->switchToBackendScaffold();
    }

    public function everyLanguageColumnHasItsOwnSummary(BackendTester $I): void
    {
        $I->useExistingSession('admin');
        $I->openModule('web_layout', self::TRANSLATED_PAGE, self::COLUMN_GERMAN, self::COMPARISON_VIEW);

        $I->waitForElement(self::COLUMN_DEFAULT . ' [data-a11y-page-summary][data-language="0"]', 30);
        $I->seeElement(self::COLUMN_GERMAN . ' [data-a11y-page-summary][data-language="1"]');
        // No summary is left above the page.
        $I->dontSeeElementInDOM('[data-a11y-column-summaries] [data-a11y-page-summary]');
        $I->seeNumberOfElementsInDOM('[data-a11y-page-summary]', 2);
    }

    public function everyColumnListsTheFindingsOfItsLanguage(BackendTester $I): void
    {
        $I->useExistingSession('admin');
        $I->openModule('web_layout', self::TRANSLATED_PAGE, self::COLUMN_GERMAN, self::COMPARISON_VIEW);
        $I->waitForJS(self::LISTS_READY, 120);

        $I->click(self::COLUMN_DEFAULT . ' [data-a11y-summary-toggle]');
        $I->click(self::COLUMN_GERMAN . ' [data-a11y-summary-toggle]');

        // The image without alternative text belongs to the default language.
        $I->seeElement(self::COLUMN_DEFAULT . ' [data-a11y-image-findings-body] li');
        $I->dontSeeElement(self::COLUMN_GERMAN . ' [data-a11y-image-findings-body] li');
        $I->see('No findings', self::COLUMN_GERMAN . ' [data-a11y-image-findings-body]');
        $I->seeElement('#element-tt_content-3 [data-a11y-element-hint]');
        $I->dontSeeElement('#element-tt_content-4 [data-a11y-element-hint]');
        // Both languages are shown, so there are no findings "in other languages".
        $I->dontSeeElement('[data-a11y-image-findings-other-languages]');
    }

    public function checkAgainWorksPerColumn(BackendTester $I): void
    {
        $I->useExistingSession('admin');
        $I->openModule('web_layout', self::TRANSLATED_PAGE, self::COLUMN_GERMAN, self::COMPARISON_VIEW);
        $I->waitForJS(self::LISTS_READY, 120);
        $I->click(self::COLUMN_GERMAN . ' [data-a11y-summary-toggle]');

        $I->click(self::COLUMN_GERMAN . ' [data-a11y-image-findings-recheck]');

        $I->waitForJS(
            'return document.querySelector(\'[data-a11y-image-findings][data-language="1"] [data-a11y-image-findings-live]\')?.textContent.trim() !== "";',
            90,
        );
        // The column of the default language has not been asked.
        $I->waitForJS(
            'return document.querySelector(\'[data-a11y-image-findings][data-language="0"] [data-a11y-image-findings-live]\')?.textContent.trim() === "";',
            5,
        );
    }

    #[Group('axe')]
    public function columnSummariesHaveNoAccessibilityViolations(BackendTester $I): void
    {
        $I->useExistingSession('admin');
        $I->openModule('web_layout', self::TRANSLATED_PAGE, self::COLUMN_GERMAN, self::COMPARISON_VIEW);
        $I->waitForJS(self::LISTS_READY, 120);
        $I->click(self::COLUMN_DEFAULT . ' [data-a11y-summary-toggle]');
        $I->click(self::COLUMN_GERMAN . ' [data-a11y-summary-toggle]');

        $I->runAxe(self::COLUMN_DEFAULT . ' [data-a11y-page-summary]');
        $I->runAxe(self::COLUMN_GERMAN . ' [data-a11y-page-summary]');
    }
}
