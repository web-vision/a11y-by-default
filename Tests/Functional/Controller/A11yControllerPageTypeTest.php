<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Controller;

use FGTCLB\A11yByDefault\Controller\A11yController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\VisibilityAspect;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * A page without content of its own to check shows a notice instead of the scan, and points to the page that has
 * the content where there is one.
 */
final class A11yControllerPageTypeTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected function setUp(): void
    {
        parent::setUp();
        GeneralUtility::mkdir_deep(Environment::getPublicPath() . '/fileadmin');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Backend/PageContentSource.csv');
        $this->importCSVDataSet(sprintf(
            __DIR__ . '/../Fixtures/Backend/PageContentSourceLinks%d.csv',
            (new Typo3Version())->getMajorVersion(),
        ));
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
        $this->get(Context::class)->setAspect('visibility', new VisibilityAspect(true, true, false, true));
        $this->get(Router::class)->addRoute('web_a11y_by_default', new Route('/module/web/a11y-by-default', [
            '_identifier' => 'web_a11y_by_default',
            'packageName' => 'fgtclb/a11y-by-default',
        ]));
    }

    private function renderModule(int $pageUid): string
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['id' => $pageUid])
            ->withAttribute('route', new Route('/module/web/a11y-by-default', [
                '_identifier' => 'web_a11y_by_default',
                'packageName' => 'fgtclb/a11y-by-default',
            ]))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));

        return (string)$this->get(A11yController::class)->index($request)->getBody();
    }

    private function assertNoScan(string $body): void
    {
        $this->assertStringNotContainsString('id="a11y-app"', $body);
        $this->assertStringNotContainsString('id="a11y-engine-select"', $body);
        $this->assertStringNotContainsString('id="a11y-scan-button"', $body);
        $this->assertStringNotContainsString('id="a11y-view-tab-developer"', $body);
        $this->assertStringNotContainsString('id="a11y-scanned-language"', $body);
        // The import map may list every module of the extension; the script tag is what loads it.
        $this->assertDoesNotMatchRegularExpression('#<script type="module"[^>]* src="[^"]*/a11y-module\.js#', $body);
    }

    #[Test]
    #[DataProvider('pagesWithoutFrontend')]
    public function aPageWithoutFrontendShowsANoticeInsteadOfTheScan(int $pageUid): void
    {
        $body = $this->renderModule($pageUid);

        $this->assertStringContainsString(
            'This page has no frontend, so there is nothing to check. Select another page in the page tree.',
            $body,
        );
        $this->assertNoScan($body);
    }

    public static function pagesWithoutFrontend(): \Generator
    {
        yield 'folder' => ['pageUid' => 10];
        yield 'spacer' => ['pageUid' => 11];
        yield 'recycler' => ['pageUid' => 12];
    }

    #[Test]
    #[DataProvider('pagesShowingAnotherPage')]
    public function aPageShowingAnotherPageLinksToThatPageInTheModule(int $pageUid, string $notice): void
    {
        $body = $this->renderModule($pageUid);

        $this->assertStringContainsString($notice, $body);
        $this->assertMatchesRegularExpression('#<a href="[^"]*/module/web/a11y-by-default[^"]*[?&;]id=1(&|")[^>]*>Root</a>#', $body);
        $this->assertNoScan($body);
    }

    public static function pagesShowingAnotherPage(): \Generator
    {
        yield 'shortcut' => [
            'pageUid' => 13,
            'notice' => 'This page is a shortcut and has no content of its own to check. Check the page it leads to instead:',
        ];
        yield 'mount point showing the mounted page' => [
            'pageUid' => 19,
            'notice' => 'This page shows the content of another page and has no content of its own to check. Check the mounted page instead:',
        ];
        yield 'link to a page' => [
            'pageUid' => 30,
            'notice' => 'This page links to another page and has no content of its own to check. Check the linked page instead:',
        ];
    }

    #[Test]
    #[DataProvider('pagesWithoutAPageToCheck')]
    public function aPageWithoutAPageToCheckSaysWhy(int $pageUid, string $notice): void
    {
        $body = $this->renderModule($pageUid);

        $this->assertStringContainsString($notice, $body);
        $this->assertStringNotContainsString('>Root</a>', $body);
        $this->assertNoScan($body);
    }

    public static function pagesWithoutAPageToCheck(): \Generator
    {
        yield 'shortcut without target' => [
            'pageUid' => 22,
            'notice' => 'This page is a shortcut, but the page it leads to cannot be determined. There is nothing to check here.',
        ];
        yield 'mount point of a page that does not exist' => [
            'pageUid' => 21,
            'notice' => 'This page shows the content of another page, but that page cannot be determined. There is nothing to check here.',
        ];
        yield 'link to a page that does not exist' => [
            'pageUid' => 37,
            'notice' => 'This page links to another page, but that page cannot be determined. There is nothing to check here.',
        ];
        yield 'link to a file' => [
            'pageUid' => 31,
            'notice' => 'This page links to the file price-list.pdf, so there is nothing to check here.',
        ];
        yield 'link to an e-mail address' => [
            'pageUid' => 32,
            'notice' => 'This page links to the e-mail address info@example.com, so there is nothing to check here.',
        ];
        yield 'link to an external address, escaped' => [
            'pageUid' => 33,
            'notice' => 'This page links to the external address https://example.com/prices?from=1&amp;to=2, so there is nothing to check here.',
        ];
        yield 'link to a telephone number' => [
            'pageUid' => 34,
            'notice' => 'This page links to the telephone number +49301234567, so there is nothing to check here.',
        ];
        yield 'link without target' => [
            'pageUid' => 35,
            'notice' => 'This page is a link without a target, so there is nothing to check here.',
        ];
        yield 'link of an unknown kind' => [
            'pageUid' => 36,
            'notice' => 'This page links to unknown:value, so there is nothing to check here.',
        ];
    }

    /**
     * TYPO3 14 has no random subpage any more.
     */
    #[Test]
    #[Group('not-core-14')]
    public function aShortcutToARandomSubpageSendsToItsSubpages(): void
    {
        $body = $this->renderModule(16);

        $this->assertStringContainsString(
            'This page is a shortcut to a random subpage and has no content of its own to check. Check its subpages instead.',
            $body,
        );
        $this->assertNoScan($body);
    }

    #[Test]
    public function noPageSelectedShowsTheNoticeWithoutTheScan(): void
    {
        $body = $this->renderModule(0);

        $this->assertStringContainsString('Please select a page from the page tree to run the accessibility check.', $body);
        $this->assertNoScan($body);
    }

    #[Test]
    #[DataProvider('pagesWithContentOfTheirOwn')]
    public function aPageWithContentOfItsOwnShowsTheScan(int $pageUid): void
    {
        $body = $this->renderModule($pageUid);

        $this->assertStringContainsString('id="a11y-app"', $body);
        $this->assertStringContainsString('id="a11y-scan-button"', $body);
        $this->assertMatchesRegularExpression('#<script type="module"[^>]* src="[^"]*/a11y-module\.js#', $body);
    }

    public static function pagesWithContentOfTheirOwn(): \Generator
    {
        yield 'standard page' => ['pageUid' => 1];
        yield 'mount point showing its own content' => ['pageUid' => 20];
    }

    #[Test]
    public function anEditorSeesTheScanOfAPageInTheirMount(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Backend/be_users_section_editor.csv');
        $this->setUpBackendUser(5);

        $body = $this->renderModule(52);

        $this->assertStringContainsString('id="a11y-scan-button"', $body);
    }

    #[Test]
    #[DataProvider('pagesLeadingOutOfTheMount')]
    public function aTargetOutsideTheMountOfTheEditorIsNotNamed(int $pageUid, string $notice): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Backend/be_users_section_editor.csv');
        $this->setUpBackendUser(5);

        $body = $this->renderModule($pageUid);

        $this->assertStringContainsString($notice, $body);
        $this->assertStringNotContainsString('>Root</a>', $body);
        $this->assertDoesNotMatchRegularExpression('#/module/web/a11y-by-default[^"]*[?&;]id=1(&|")#', $body);
        $this->assertNoScan($body);
    }

    public static function pagesLeadingOutOfTheMount(): \Generator
    {
        yield 'shortcut' => [
            'pageUid' => 55,
            'notice' => 'This page is a shortcut, but the page it leads to cannot be determined. There is nothing to check here.',
        ];
        yield 'mount point' => [
            'pageUid' => 56,
            'notice' => 'This page shows the content of another page, but that page cannot be determined. There is nothing to check here.',
        ];
        yield 'link to a page' => [
            'pageUid' => 38,
            'notice' => 'This page links to another page, but that page cannot be determined. There is nothing to check here.',
        ];
    }

    #[Test]
    #[DataProvider('pagesOutsideTheMount')]
    public function aPageOutsideTheMountOfTheEditorShowsNothingOfIt(int $pageUid, string $hidden): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Backend/be_users_section_editor.csv');
        $this->setUpBackendUser(5);

        $body = $this->renderModule($pageUid);

        $this->assertStringContainsString('This page does not exist, or you have no access to it.', $body);
        $this->assertStringNotContainsString($hidden, $body);
        $this->assertNoScan($body);
    }

    public static function pagesOutsideTheMount(): \Generator
    {
        yield 'standard page' => ['pageUid' => 1, 'hidden' => 'data-contextmenu-uid="1"'];
        yield 'link to an external address' => ['pageUid' => 33, 'hidden' => 'example.com'];
        yield 'shortcut' => ['pageUid' => 13, 'hidden' => 'Shortcut to a page'];
    }
}
