<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\EventListener;

use FGTCLB\A11yByDefault\Backend\ModuleLanguageSelectorInterface;
use FGTCLB\A11yByDefault\EventListener\PageLayoutHeaderListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Context\PageContextFactory;
use TYPO3\CMS\Backend\Controller\Event\ModifyPageLayoutContentEvent;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * What the summary above the page module hands to the scan: the URL of the image findings with the languages the
 * page module shows, and the preview of the language it scans.
 */
final class PageLayoutHeaderListenerLanguageTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Backend/PageModuleLanguages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Backend/PageLayoutContentFactsLanguages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/developer_corner_be_users.csv');
        // The FAL objects of the content facts hash the content of the original file.
        file_put_contents(Environment::getPublicPath() . '/fileadmin/photo.webp', 'stub-image-content');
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
    fallbackType: strict
  -
    title: French
    enabled: true
    languageId: 2
    base: /fr/
    locale: fr_FR.UTF-8
    fallbackType: fallback
    fallbacks: '0'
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

    /**
     * @return iterable<string, array{bool, int|list<int>, string, non-empty-string}>
     */
    public static function views(): iterable
    {
        yield 'default language' => [false, 0, 'languages=0', 'http://localhost/translated'];
        yield 'translation' => [false, 1, 'languages=1', 'http://localhost/de/translated'];
        // Every language column has a summary of its own; the first is the one of the default language. What the
        // other columns show is told apart from "other languages" by the parameter "shown". The columns
        // themselves are covered by PageLayoutHeaderListenerComparisonColumnsTest.
        yield 'comparison view' => [true, [0, 1], 'languages=0&shown=0,1', 'http://localhost/translated'];
        yield 'comparison view, translation selected alone' => [true, [1], 'languages=0&shown=0,1', 'http://localhost/translated'];
    }

    /**
     * @param int|list<int> $selection
     * @param non-empty-string $expectedPreviewStart
     */
    #[Test]
    #[DataProvider('views')]
    public function limitsTheFindingsAndScansThePreviewOfThePageModuleLanguage(
        bool $comparison,
        int|array $selection,
        string $expectedLanguages,
        string $expectedPreviewStart,
    ): void {
        $content = $this->renderHeader($this->pageModuleRequest($comparison, $selection));

        $providers = $this->decodeAttribute($content, 'data-issue-providers');
        $this->assertStringContainsString($expectedLanguages, $providers['image-check']);
        $this->assertStringStartsWith($expectedPreviewStart, $this->attribute($content, 'data-preview-uri'));
    }

    /**
     * @return iterable<string, array{bool, int|list<int>, list<int>, list<string>}>
     */
    public static function contentFactsOfTheScannedLanguage(): iterable
    {
        yield 'default language' => [
            false,
            0,
            [10, 12, 13, 15],
            ['Alt default translated', 'Alt default only', 'Alt default with hidden translation'],
        ];
        // The comparison view scans the default language, so its facts are those of the default language alone.
        yield 'comparison view' => [
            true,
            [0, 1],
            [10, 12, 13, 15],
            ['Alt default translated', 'Alt default only', 'Alt default with hidden translation'],
        ];
        // "strict": the preview leaves out default content without a translation.
        yield 'translation, strict' => [false, 1, [11, 12], ['Alt Deutsch']];
        // "fallback": the preview shows default content without a translation, a hidden translation included.
        yield 'translation, fallback' => [
            false,
            2,
            [12, 13, 14, 15],
            ['Alt default only', 'Alt français', 'Alt default with hidden translation'],
        ];
    }

    /**
     * @param int|list<int> $selection
     * @param list<int> $expectedUids
     * @param list<string> $expectedAlternatives
     */
    #[Test]
    #[DataProvider('contentFactsOfTheScannedLanguage')]
    public function sendsTheContentFactsOfTheScannedLanguageOnly(
        bool $comparison,
        int|array $selection,
        array $expectedUids,
        array $expectedAlternatives,
    ): void {
        $content = $this->renderHeader($this->pageModuleRequest($comparison, $selection));

        $facts = $this->decodeAttribute($content, 'data-content-facts');
        $alternatives = [];
        foreach ($facts as $elementFacts) {
            foreach ($elementFacts['images'] as $image) {
                $alternatives[] = $image['alternative'];
            }
        }
        $uids = array_keys($facts);
        sort($uids);
        sort($alternatives);
        sort($expectedAlternatives);
        $this->assertSame($expectedUids, $uids);
        $this->assertSame($expectedAlternatives, $alternatives);
    }

    /**
     * @return iterable<string, array{bool, int|list<int>}>
     */
    public static function selectionsWithALanguageWithoutAccess(): iterable
    {
        yield 'translation without access' => [false, 1];
        yield 'comparison view with a translation without access' => [true, [0, 1]];
    }

    /**
     * @param int|list<int> $selection
     */
    #[Test]
    #[DataProvider('selectionsWithALanguageWithoutAccess')]
    public function neverSendsTheContentFactsOfALanguageTheUserMayNotAccess(bool $comparison, int|array $selection): void
    {
        $this->setUpBackendUser(6);

        $content = $this->renderHeader($this->pageModuleRequest($comparison, $selection));

        $this->assertStringNotContainsString('Alt Deutsch', $content);
        $this->assertStringNotContainsString('Translated (de)', $content);
        $this->assertStringNotContainsString('/de/', $content);
    }

    /**
     * @return iterable<string, array{bool, int|list<int>, int}>
     */
    public static function scannedLanguages(): iterable
    {
        yield 'default language' => [false, 0, 0];
        yield 'translation' => [false, 1, 1];
        yield 'comparison view' => [true, [0, 1], 0];
        yield 'comparison view, translation selected alone' => [true, [1], 0];
    }

    /**
     * The link of the summary opens the module in the language the summary scanned, whatever the module showed
     * last: TYPO3 13.4 keeps that in the module data of the user, TYPO3 14.3 in the page preferences, which the
     * page module stored with its own selection.
     *
     * @param int|list<int> $selection
     */
    #[Test]
    #[DataProvider('scannedLanguages')]
    public function opensTheModuleInTheScannedLanguage(bool $comparison, int|array $selection, int $expectedLanguage): void
    {
        $content = $this->renderHeader($this->pageModuleRequest($comparison, $selection));

        parse_str((string)parse_url($this->attribute($content, 'data-module-url'), PHP_URL_QUERY), $query);
        $request = $this->withBackendAttributes(
            (new ServerRequest('https://example.com/'))
                ->withQueryParams($query)
                ->withAttribute('route', new Route('/module/web/a11y-by-default', ['_identifier' => 'web_a11y_by_default', 'packageName' => 'fgtclb/a11y-by-default'])),
        );
        if (!class_exists(PageContextFactory::class)) {
            // What the backend module middleware does: the stored module data, overridden by the module data keys
            // of the request. The stored language is another one than the scanned.
            $module = $this->get(ModuleProvider::class)->getModule('web_a11y_by_default');
            $this->assertNotNull($module);
            $request = $request->withAttribute('moduleData', ModuleData::createFromModule($module, array_replace(
                ['language' => 1 - $expectedLanguage],
                array_intersect_key($query, $module->getDefaultModuleData()),
            )));
        } else {
            $request = $request->withAttribute('moduleData', new ModuleData('web_a11y_by_default', []));
            $request = $request->withAttribute(
                'pageContext',
                $this->get(PageContextFactory::class)->createFromRequest($request, 2, $GLOBALS['BE_USER']),
            );
        }

        $this->assertSame(
            $expectedLanguage,
            $this->get(ModuleLanguageSelectorInterface::class)->resolve($request, 2)->selectedId,
        );
    }

    #[Test]
    public function doesNotLimitTheFindingsOutsideThePageAndAccessibilityModules(): void
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['id' => 2])
            ->withAttribute('route', new Route('/module/web/list', ['_identifier' => 'web_list', 'packageName' => 'typo3/cms-backend']))
            ->withAttribute('moduleData', new ModuleData('web_list', []));

        $content = $this->renderHeader($this->withBackendAttributes($request));

        $providers = $this->decodeAttribute($content, 'data-issue-providers');
        $this->assertStringNotContainsString('languages=', $providers['image-check']);
        $this->assertStringStartsWith('http://localhost/translated', $this->attribute($content, 'data-preview-uri'));
    }

    #[Test]
    public function limitsTheFindingsToTheDefaultLanguageInTheAccessibilityModuleWithoutSelection(): void
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['id' => 2])
            ->withAttribute('route', new Route('/module/web/a11y-by-default', ['_identifier' => 'web_a11y_by_default', 'packageName' => 'fgtclb/a11y-by-default']))
            ->withAttribute('moduleData', new ModuleData('web_a11y_by_default', []));

        $content = $this->renderHeader($this->withBackendAttributes($request));

        $providers = $this->decodeAttribute($content, 'data-issue-providers');
        $this->assertStringContainsString('languages=0', $providers['image-check']);
    }

    /**
     * @param int|list<int> $selection
     */
    private function pageModuleRequest(bool $comparison, int|array $selection): ServerRequestInterface
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withAttribute('route', new Route('/module/web/layout', ['_identifier' => 'web_layout', 'packageName' => 'typo3/cms-backend']));
        if (!class_exists(PageContextFactory::class)) {
            return $this->withBackendAttributes(
                $request
                    ->withQueryParams(['id' => 2])
                    ->withAttribute('moduleData', new ModuleData('web_layout', ['language' => (int)(is_array($selection) ? end($selection) : $selection), 'function' => $comparison ? 2 : 1])),
            );
        }

        $request = $request
            ->withQueryParams(['id' => 2, 'languages' => (array)$selection])
            ->withAttribute('moduleData', new ModuleData('web_layout', ['viewMode' => $comparison ? 2 : 1]));
        $request = $this->withBackendAttributes($request);

        return $request->withAttribute(
            'pageContext',
            $this->get(PageContextFactory::class)->createFromRequest($request, 2, $GLOBALS['BE_USER']),
        );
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

    /**
     * @return array<array-key, mixed>
     */
    private function decodeAttribute(string $html, string $name): array
    {
        return json_decode($this->attribute($html, $name), true, flags: JSON_THROW_ON_ERROR);
    }
}
