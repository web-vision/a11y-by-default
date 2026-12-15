<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\EventListener;

use Composer\InstalledVersions;
use FGTCLB\A11yByDefault\EventListener\PageLayoutHeaderListener;
use FGTCLB\A11yByDefault\Frontend\ScanSignature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Context\PageContextFactory;
use TYPO3\CMS\Backend\Controller\Event\ModifyPageLayoutContentEvent;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * With EXT:workspaces loaded: only then the preview link of the core leads to the comparison of the live and the
 * workspace version, which the summary must not scan.
 */
final class PageLayoutHeaderListenerWorkspaceTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'a11y_by_default' => [
                'features' => ['workspaces' => '1'],
            ],
        ],
    ];

    protected function setUp(): void
    {
        if (!InstalledVersions::isInstalled('typo3/cms-workspaces')) {
            $this->markTestSkipped('typo3/cms-workspaces is not installed.');
        }
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Backend/PageModuleLanguages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Backend/ScanPreviewUriWorkspace.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/developer_corner_be_users.csv');
        $path = Environment::getConfigPath() . '/sites/testing/config.yaml';
        GeneralUtility::mkdir_deep(dirname($path));
        GeneralUtility::writeFile($path, <<<YAML
rootPageId: 1
base: 'http://localhost/'
languages:
  -
    title: English
    enabled: true
    languageId: 0
    base: /
    locale: en_US.UTF-8
  -
    title: German
    enabled: true
    languageId: 1
    base: /de/
    locale: de_DE.UTF-8
YAML, true);
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
        $this->get(Router::class)->addRoute(
            'web_a11y_by_default',
            new Route('/module/web/a11y-by-default', ['_identifier' => 'web_a11y_by_default', 'packageName' => 'fgtclb/a11y-by-default']),
        );
        $this->get(Router::class)->addRoute(
            'ajax_a11y_by_default_page_issues',
            new Route('/ajax/a11y-by-default/page-issues', ['_identifier' => 'ajax_a11y_by_default_page_issues']),
        );
    }

    protected function tearDown(): void
    {
        if (!InstalledVersions::isInstalled('typo3/cms-workspaces')) {
            return;
        }
        parent::tearDown();
    }

    #[Test]
    public function scansTheWorkspaceVersionOfThePageAlone(): void
    {
        $GLOBALS['BE_USER']->workspace = 1;
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect(1));
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['id' => 2])
            ->withAttribute('route', new Route('/module/web/list', ['_identifier' => 'web_list', 'packageName' => 'typo3/cms-backend']))
            ->withAttribute('moduleData', new ModuleData('web_list', []));

        $content = $this->renderHeader($this->withBackendAttributes($request));

        $this->assertSame(
            'http://localhost/translated?ADMCMD_prev=IGNORE&tx_a11ybydefault_scan='
                . (new ScanSignature(new HashService()))->forPage(1, 2),
            $this->attribute($content, 'data-preview-uri'),
        );
    }

    /**
     * As in the live workspace: a page without frontend gets no summary, only the line that says why.
     */
    #[Test]
    #[DataProvider('foldersInAWorkspace')]
    public function rendersNoSummaryForAFolderInAWorkspace(int $pageId): void
    {
        $GLOBALS['BE_USER']->workspace = 1;
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect(1));
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['id' => $pageId])
            ->withAttribute('route', new Route('/module/web/list', ['_identifier' => 'web_list', 'packageName' => 'typo3/cms-backend']))
            ->withAttribute('moduleData', new ModuleData('web_list', []));

        $content = $this->renderHeader($this->withBackendAttributes($request));

        $this->assertStringNotContainsString('data-a11y-summary', $content);
        $this->assertStringContainsString('This page has no frontend, so there is nothing to check.', $content);
    }

    public static function foldersInAWorkspace(): \Generator
    {
        yield 'folder in every workspace' => ['pageId' => 20];
        yield 'page that is a folder in the workspace only' => ['pageId' => 25];
    }

    private function withBackendAttributes(ServerRequestInterface $request): ServerRequestInterface
    {
        $request = $request->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));

        return $request->withAttribute('site', $this->get(SiteFinder::class)->getSiteByRootPageId(1));
    }

    private function renderHeader(ServerRequestInterface $request): string
    {
        $moduleTemplate = $this->get(ModuleTemplateFactory::class)->create($request);
        $eventReflection = new \ReflectionClass(ModifyPageLayoutContentEvent::class);
        $arguments = [$request, $moduleTemplate];
        // TYPO3 14.3 requires a PageContext as third constructor argument, 13.4 accepts two arguments only.
        if ($eventReflection->getConstructor()?->getNumberOfParameters() === 3 && class_exists(PageContextFactory::class)) {
            $arguments[] = $this->get(PageContextFactory::class)->createFromRequest($request, 2, $GLOBALS['BE_USER']);
        }
        $event = $eventReflection->newInstanceArgs($arguments);

        $this->get(PageLayoutHeaderListener::class)($event);

        return $event->getHeaderContent();
    }

    private function attribute(string $html, string $name): string
    {
        if (preg_match('#' . preg_quote($name, '#') . '="([^"]*)"#', $html, $matches) !== 1) {
            $this->fail(sprintf('Attribute "%s" is missing.', $name));
        }

        return html_entity_decode($matches[1], ENT_QUOTES);
    }
}
