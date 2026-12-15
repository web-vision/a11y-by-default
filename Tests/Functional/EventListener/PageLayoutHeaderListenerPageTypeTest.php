<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\EventListener;

use FGTCLB\A11yByDefault\EventListener\PageLayoutHeaderListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Context\PageContextFactory;
use TYPO3\CMS\Backend\Controller\Event\ModifyPageLayoutContentEvent;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\VisibilityAspect;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * A page without content of its own to check gets no summary, no script and no labels in the page module. Where the
 * core says nothing about the page, one line says why there is nothing to check.
 */
final class PageLayoutHeaderListenerPageTypeTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected function setUp(): void
    {
        parent::setUp();
        GeneralUtility::mkdir_deep(Environment::getPublicPath() . '/fileadmin');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/developer_corner_be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Backend/PageContentSource.csv');
        $this->importCSVDataSet(sprintf(
            __DIR__ . '/../Fixtures/Backend/PageContentSourceLinks%d.csv',
            (new Typo3Version())->getMajorVersion(),
        ));
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
        $this->get(Context::class)->setAspect('visibility', new VisibilityAspect(true, true, false, true));
        $this->get(Router::class)->addRoute(
            'web_a11y_by_default',
            new Route('/module/web/a11y-by-default', [
                '_identifier' => 'web_a11y_by_default',
                'packageName' => 'fgtclb/a11y-by-default',
            ])
        );
    }

    private function createEvent(int $pageId): ModifyPageLayoutContentEvent
    {
        $route = new Route('/module/web/layout', [
            '_identifier' => 'web_layout',
            'packageName' => 'typo3/cms-backend',
        ]);
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['id' => $pageId])
            ->withAttribute('route', $route)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $request = $request->withAttribute('site', new Site('test', 1, ['base' => 'https://example.com/']));
        $moduleTemplate = $this->get(ModuleTemplateFactory::class)->create($request);

        // TYPO3 14.3 requires a PageContext as third constructor argument, 13.4 accepts two arguments only.
        $eventReflection = new \ReflectionClass(ModifyPageLayoutContentEvent::class);
        $arguments = [$request, $moduleTemplate];
        if ($eventReflection->getConstructor()?->getNumberOfParameters() === 3 && class_exists(PageContextFactory::class)) {
            $arguments[] = $this->get(PageContextFactory::class)->createFromRequest($request, $pageId, $GLOBALS['BE_USER']);
        }

        return $eventReflection->newInstanceArgs($arguments);
    }

    #[Test]
    #[DataProvider('pagesTheCoreExplains')]
    public function rendersNothingForAPageTheCoreExplains(int $pageId): void
    {
        $event = $this->createEvent($pageId);

        $this->get(PageLayoutHeaderListener::class)($event);

        $this->assertSame('', $event->getHeaderContent());
        $this->assertNoScanAssets();
    }

    public static function pagesTheCoreExplains(): \Generator
    {
        yield 'shortcut' => ['pageId' => 13];
        yield 'shortcut to a random subpage' => ['pageId' => 16];
        yield 'shortcut without target' => ['pageId' => 22];
        yield 'link to a page' => ['pageId' => 30];
        yield 'link to an external address' => ['pageId' => 33];
    }

    #[Test]
    #[DataProvider('pagesTheCoreDoesNotExplain')]
    public function saysWhyThereIsNothingToCheckWhereTheCoreDoesNot(int $pageId, string $notice): void
    {
        $event = $this->createEvent($pageId);

        $this->get(PageLayoutHeaderListener::class)($event);

        $this->assertStringContainsString($notice, $event->getHeaderContent());
        $this->assertStringNotContainsString('data-a11y-summary', $event->getHeaderContent());
        $this->assertNoScanAssets();
    }

    public static function pagesTheCoreDoesNotExplain(): \Generator
    {
        $noFrontend = 'This page has no frontend, so there is nothing to check. Select another page in the page tree.';
        yield 'folder' => ['pageId' => 10, 'notice' => $noFrontend];
        yield 'spacer' => ['pageId' => 11, 'notice' => $noFrontend];
        yield 'recycler, no page type since TYPO3 13' => ['pageId' => 12, 'notice' => $noFrontend];
        yield 'mount point showing the mounted page' => [
            'pageId' => 19,
            'notice' => 'This page shows the content of another page and has no content of its own to check. Check the mounted page instead:',
        ];
    }

    #[Test]
    public function linksTheMountedPageInTheAccessibilityModule(): void
    {
        $event = $this->createEvent(19);

        $this->get(PageLayoutHeaderListener::class)($event);

        $this->assertMatchesRegularExpression('#<a href="[^"]*/module/web/a11y-by-default[^"]*[?&;]id=1(&|")[^>]*>Root</a>#', $event->getHeaderContent());
    }

    private function assertNoScanAssets(): void
    {
        $pageRenderer = $this->get(PageRenderer::class);
        $this->assertStringNotContainsString(
            '@fgtclb/a11y-by-default/',
            (string)json_encode($pageRenderer->getJavaScriptRenderer()->toArray(), JSON_UNESCAPED_SLASHES),
        );
        $this->assertNotContains(
            'EXT:a11y_by_default/Resources/Private/Language/locallang.xlf',
            // getState(): the getter of the label files is deprecated since TYPO3 14.3.
            array_column($pageRenderer->getState()['inlineLanguageLabelFiles'] ?? [], 'fileRef'),
        );
    }

    #[Test]
    #[DataProvider('pagesWithContentOfTheirOwn')]
    public function rendersTheSummaryForAPageWithContentOfItsOwn(int $pageId): void
    {
        $event = $this->createEvent($pageId);

        $this->get(PageLayoutHeaderListener::class)($event);

        $this->assertStringContainsString('data-a11y-summary', $event->getHeaderContent());
        $this->assertStringContainsString(
            PageLayoutHeaderListener::JAVASCRIPT_MODULE,
            (string)json_encode($this->get(PageRenderer::class)->getJavaScriptRenderer()->toArray(), JSON_UNESCAPED_SLASHES),
        );
    }

    public static function pagesWithContentOfTheirOwn(): \Generator
    {
        yield 'standard page' => ['pageId' => 1];
        yield 'mount point showing its own content' => ['pageId' => 20];
    }
}
