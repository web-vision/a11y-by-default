<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Backend;

use FGTCLB\A11yByDefault\Backend\PageModuleLanguagesInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Context\PageContextFactory;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The same expectations hold on TYPO3 13.4 and 14.3, only the way the page module stores its selection differs:
 * the module data of 13.4 ("language", "function"), the page context of 14.3 ("viewMode", "languages").
 */
final class PageModuleLanguagesTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Backend/PageModuleLanguages.csv');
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
    }

    /**
     * @return iterable<string, array{bool, int|list<int>, list<int>|null}>
     */
    public static function selections(): iterable
    {
        yield 'layout view, default language' => [false, 0, [0]];
        yield 'layout view, translation' => [false, 1, [1]];
        yield 'comparison view, default language only' => [true, [0], [0]];
        yield 'comparison view, translation next to the default language' => [true, [0, 1], [0, 1]];
        // Coming from the layout view of a translation, the selection lacks the default language, which the
        // comparison view shows first all the same.
        yield 'comparison view, translation selected alone' => [true, [1], [0, 1]];
    }

    /**
     * @param int|list<int> $selection
     * @param list<int>|null $expected
     */
    #[Test]
    #[DataProvider('selections')]
    public function resolvesTheLanguagesOfThePageModule(bool $comparison, int|array $selection, ?array $expected): void
    {
        $request = $this->pageModuleRequest($comparison, $selection);

        $this->assertSame($expected, $this->get(PageModuleLanguagesInterface::class)->visible($request));
    }

    /**
     * @return iterable<string, array{bool, int|list<int>, list<int>|null}>
     */
    public static function columns(): iterable
    {
        yield 'layout view, default language' => [false, 0, null];
        yield 'layout view, translation' => [false, 1, null];
        yield 'comparison view, default language only' => [true, [0], [0]];
        yield 'comparison view, translation next to the default language' => [true, [0, 1], [0, 1]];
        yield 'comparison view, translation selected alone' => [true, [1], [0, 1]];
    }

    /**
     * @param int|list<int> $selection
     * @param list<int>|null $expected
     */
    #[Test]
    #[DataProvider('columns')]
    public function resolvesTheLanguageColumnsOfTheComparisonView(bool $comparison, int|array $selection, ?array $expected): void
    {
        $request = $this->pageModuleRequest($comparison, $selection);

        $this->assertSame($expected, $this->get(PageModuleLanguagesInterface::class)->comparisonColumns($request));
    }

    #[Test]
    public function resolvesTheColumnsOfTheTranslationsOfThePageForAllLanguages(): void
    {
        // "All languages" is a selection of the comparison view in TYPO3 13.4 only.
        if (class_exists(PageContextFactory::class)) {
            $this->markTestSkipped('TYPO3 14 has no "all languages" selection in the page module.');
        }

        // The site has no further language, and a language without a translation of the page gets no column.
        $this->assertSame([0, 1], $this->get(PageModuleLanguagesInterface::class)->comparisonColumns($this->pageModuleRequest(true, -1)));
    }

    #[Test]
    public function resolvesNoColumnsOutsideThePageModule(): void
    {
        $request = (new ServerRequest())
            ->withQueryParams(['id' => 2])
            ->withAttribute('moduleData', new ModuleData('web_a11y_by_default', ['language' => 1, 'function' => 2]));

        $this->assertNull($this->get(PageModuleLanguagesInterface::class)->comparisonColumns($request));
        $this->assertNull($this->get(PageModuleLanguagesInterface::class)->comparisonColumns(new ServerRequest()));
    }

    #[Test]
    public function limitsNothingForAllLanguagesOfTheComparisonView(): void
    {
        // "All languages" is a selection of the comparison view in TYPO3 13.4 only.
        if (class_exists(PageContextFactory::class)) {
            $this->markTestSkipped('TYPO3 14 has no "all languages" selection in the page module.');
        }

        $this->assertNull($this->get(PageModuleLanguagesInterface::class)->visible($this->pageModuleRequest(true, -1)));
    }

    #[Test]
    public function limitsNothingOutsideThePageModule(): void
    {
        $request = (new ServerRequest())
            ->withQueryParams(['id' => 2])
            ->withAttribute('moduleData', new ModuleData('web_a11y_by_default', ['language' => 1, 'function' => 2]));

        $this->assertNull($this->get(PageModuleLanguagesInterface::class)->visible($request));
    }

    #[Test]
    public function limitsNothingWithoutModuleData(): void
    {
        $this->assertNull($this->get(PageModuleLanguagesInterface::class)->visible(new ServerRequest()));
    }

    /**
     * @param int|list<int> $selection
     */
    private function pageModuleRequest(bool $comparison, int|array $selection): ServerRequestInterface
    {
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        if (!class_exists(PageContextFactory::class)) {
            return (new ServerRequest())
                ->withQueryParams(['id' => 2])
                ->withAttribute('site', $site)
                ->withAttribute('moduleData', new ModuleData('web_layout', ['language' => (int)(is_array($selection) ? end($selection) : $selection), 'function' => $comparison ? 2 : 1]));
        }

        $request = (new ServerRequest())
            ->withQueryParams(['id' => 2, 'languages' => (array)$selection])
            ->withAttribute('site', $site)
            ->withAttribute('moduleData', new ModuleData('web_layout', ['viewMode' => $comparison ? 2 : 1]));

        return $request->withAttribute(
            'pageContext',
            $this->get(PageContextFactory::class)->createFromRequest($request, 2, $GLOBALS['BE_USER']),
        );
    }
}
