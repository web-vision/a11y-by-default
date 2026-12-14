<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\EventListener;

use FGTCLB\A11yByDefault\EventListener\PageLayoutHeaderListener;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Context\PageContextFactory;
use TYPO3\CMS\Backend\Controller\Event\ModifyPageLayoutContentEvent;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The fixture extension adds a partial to the "pageLayoutSummary" place and
 * makes it resolvable through page TSconfig templates.fgtclb/a11y-by-default,
 * the way an extension integrates its own list into the summary.
 */
final class PageLayoutHeaderListenerSummaryInjectionTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'a11y_by_default',
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Extensions/test_summary_injection',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/developer_corner_be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
        $this->get(Router::class)->addRoute(
            'web_a11y_by_default',
            new Route('/module/web/a11y-by-default', [
                '_identifier' => 'web_a11y_by_default',
                'packageName' => 'fgtclb/a11y-by-default',
            ])
        );
    }

    #[Test]
    public function rendersTheInjectedPartialInsideTheSummaryDetails(): void
    {
        $content = $this->renderHeader();

        $this->assertMatchesRegularExpression(
            '/<div id="a11y-summary-details-1"[^>]*data-a11y-summary-details[^>]*hidden>.*<ul data-test-summary-injection data-page-uid="1">/s',
            $content,
        );
        $this->assertStringContainsString('data-a11y-image-findings', $content);
        $this->assertStringContainsString('Injected &lt;list&gt;', $content);
    }

    #[Test]
    public function addsACollapsedToggleForTheDetails(): void
    {
        $content = $this->renderHeader();

        $this->assertMatchesRegularExpression(
            '/<button[^>]*aria-expanded="false"[^>]*aria-controls="a11y-summary-details-1"[^>]*data-a11y-summary-toggle/s',
            $content,
        );
        $this->assertStringContainsString('data-label-show="Show findings"', $content);
        $this->assertStringContainsString('data-label-hide="Hide findings"', $content);
    }

    private function renderHeader(): string
    {
        $route = new Route('/module/web/layout', ['_identifier' => 'web_layout']);
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['id' => 1])
            ->withAttribute('route', $route)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $request = $request->withAttribute('site', new Site('test', 1, ['base' => 'https://example.com/']));
        $moduleTemplate = $this->get(ModuleTemplateFactory::class)->create($request);

        // TYPO3 14.3 requires a PageContext as third constructor argument, 13.4 accepts two arguments only.
        $eventReflection = new \ReflectionClass(ModifyPageLayoutContentEvent::class);
        $arguments = [$request, $moduleTemplate];
        if ($eventReflection->getConstructor()?->getNumberOfParameters() === 3 && class_exists(PageContextFactory::class)) {
            $arguments[] = $this->get(PageContextFactory::class)->createFromRequest($request, 1, $GLOBALS['BE_USER']);
        }
        $event = $eventReflection->newInstanceArgs($arguments);
        $this->get(PageLayoutHeaderListener::class)($event);

        return $event->getHeaderContent();
    }
}
