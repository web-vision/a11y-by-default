<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\EventListener;

use FGTCLB\A11yByDefault\EventListener\PageLayoutHeaderListener;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Context\PageContextFactory;
use TYPO3\CMS\Backend\Controller\Event\ModifyPageLayoutContentEvent;
use TYPO3\CMS\Backend\Module\ModuleData;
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
 * In the language comparison view every language column gets a summary of its own, with the preview and the
 * image findings of that language. A language the backend user may not access gets none, and nothing of it is
 * rendered into the page.
 */
final class PageLayoutHeaderListenerComparisonColumnsTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Backend/ComparisonColumns.csv');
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
  -
    title: French
    enabled: true
    languageId: 2
    base: /fr/
    locale: fr_FR.UTF-8
YAML, true);
        $this->get(Router::class)->addRoute(
            'web_a11y_by_default',
            new Route('/module/web/a11y-by-default', ['_identifier' => 'web_a11y_by_default', 'packageName' => 'fgtclb/a11y-by-default']),
        );
        $this->get(Router::class)->addRoute(
            'ajax_a11y_by_default_page_issues',
            new Route('/ajax/a11y-by-default/page-issues', ['_identifier' => 'ajax_a11y_by_default_page_issues']),
        );
    }

    #[Test]
    public function rendersOneSummaryAboveThePageInTheColumnsView(): void
    {
        $this->logIn(1);

        $content = $this->renderHeader($this->pageModuleRequest(false, [1]));

        $summaries = $this->summaries($content);
        $this->assertCount(1, $summaries);
        $this->assertSame('a11y-page-summary-app', $summaries[0]['id']);
        $this->assertSame('', $summaries[0]['language']);
        $this->assertStringStartsWith('http://localhost/de/translated', $summaries[0]['previewUri']);
        $this->assertStringContainsString('languages=1', $summaries[0]['imageCheckUrl']);
        $this->assertStringNotContainsString('shown=', $summaries[0]['imageCheckUrl']);
        $this->assertStringNotContainsString('data-a11y-column-summaries', $content);
        $this->assertStringNotContainsString('data-a11y-summary-language', $content);
    }

    #[Test]
    public function rendersOneSummaryPerLanguageColumnInTheComparisonView(): void
    {
        $this->logIn(1);

        $content = $this->renderHeader($this->pageModuleRequest(true, [0, 1]));

        $summaries = $this->summaries($content);
        $this->assertSame(['a11y-page-summary-app-l0', 'a11y-page-summary-app-l1'], array_column($summaries, 'id'));
        $this->assertSame(['0', '1'], array_column($summaries, 'language'));
        $this->assertSame(['English', 'German'], array_column($summaries, 'languageTitle'));
        $this->assertMatchesRegularExpression('#^http://localhost/translated#', $summaries[0]['previewUri']);
        $this->assertMatchesRegularExpression('#^http://localhost/de/translated#', $summaries[1]['previewUri']);
        $this->assertMatchesRegularExpression('#[?&]languages=0(&|$)#', $summaries[0]['imageCheckUrl']);
        $this->assertMatchesRegularExpression('#[?&]languages=1(&|$)#', $summaries[1]['imageCheckUrl']);
        // The languages of all columns, so the server counts only the findings outside of the view as "other".
        $this->assertMatchesRegularExpression('#[?&]shown=0(,|%2C)1(&|$)#', $summaries[0]['imageCheckUrl']);
        $this->assertMatchesRegularExpression('#[?&]shown=0(,|%2C)1(&|$)#', $summaries[1]['imageCheckUrl']);
        // One wrapper above the page: where a summary stays when its column cannot be found, and the place of
        // the note on findings in the languages the view does not show.
        $this->assertSame(1, substr_count($content, 'data-a11y-column-summaries'));
        $this->assertSame(1, substr_count($content, 'data-a11y-image-findings-other-languages'));
    }

    #[Test]
    public function keepsTheElementIdsUniqueAndTheHeadingsInOrderWithSeveralSummaries(): void
    {
        $this->logIn(1);

        $content = $this->renderHeader($this->pageModuleRequest(true, [0, 1]));

        preg_match_all('/\sid="([^"]+)"/', $content, $ids);
        $this->assertSame(array_values(array_unique($ids[1])), $ids[1]);
        $this->assertContains('a11y-summary-details-2-l0', $ids[1]);
        $this->assertContains('a11y-summary-details-2-l1', $ids[1]);
        $this->assertMatchesRegularExpression('/aria-controls="a11y-summary-details-2-l1"/', $content);
        // The column header of TYPO3 13.4 ends in the language title (h2), the one of 14.3 in the page title (h1);
        // the heading of the list follows one level below.
        $level = class_exists(PageContextFactory::class) ? 2 : 3;
        $this->assertSame(2, preg_match_all('#<h' . $level . ' class="h6">Findings for editors</h' . $level . '>#', $content));
        $this->assertSame(2, substr_count($content, 'data-group-heading-level="' . ($level + 1) . '"'));
        // The buttons of the columns have the same label, so each names its language for screen readers.
        $this->assertSame(2, preg_match_all('#<span class="visually-hidden">\(German\)</span>#', $content));
        // Names the language while a summary is not in its column.
        $this->assertMatchesRegularExpression('#<h2[^>]*data-a11y-summary-language[^>]*>German</h2>#', $content);
    }

    #[Test]
    public function rendersASummaryForEveryColumnOfSeveralTranslations(): void
    {
        $this->logIn(1);

        $content = $this->renderHeader($this->pageModuleRequest(true, [1, 2]));

        $summaries = $this->summaries($content);
        $this->assertSame(['0', '1', '2'], array_column($summaries, 'language'));
        $this->assertMatchesRegularExpression('#^http://localhost/fr/translated#', $summaries[2]['previewUri']);
        $this->assertMatchesRegularExpression('#[?&]shown=0(,|%2C)1(,|%2C)2(&|$)#', $summaries[2]['imageCheckUrl']);
    }

    #[Test]
    public function rendersTheSummaryInTheOnlyColumnOfTheComparisonView(): void
    {
        $this->logIn(1);

        $content = $this->renderHeader($this->pageModuleRequest(true, [0]));

        $this->assertSame(['a11y-page-summary-app-l0'], array_column($this->summaries($content), 'id'));
    }

    #[Test]
    public function limitsTheContentFactsToTheLanguageOfTheColumn(): void
    {
        $this->logIn(1);

        $summaries = $this->summaries($this->renderHeader($this->pageModuleRequest(true, [0, 1])));

        // 12 is content in "all languages", which every column shows.
        $this->assertSame([10, 12], array_keys($summaries[0]['contentFacts']));
        $this->assertSame([11, 12], array_keys($summaries[1]['contentFacts']));
    }

    #[Test]
    public function sendsNothingOfATranslationTheUserMayNotAccess(): void
    {
        $this->logIn(6);

        $content = $this->renderHeader($this->pageModuleRequest(true, [0, 1]));

        $summaries = $this->summaries($content);
        $this->assertSame(['0'], array_column($summaries, 'language'));
        $this->assertMatchesRegularExpression('#[?&]shown=0(&|$)#', $summaries[0]['imageCheckUrl']);
        $this->assertStringNotContainsString('/de/', $content);
        $this->assertStringNotContainsString('German', $content);
        $this->assertStringNotContainsString('Deutsche Ueberschrift', $content);
        $this->assertStringNotContainsString('languages=1', $content);
    }

    #[Test]
    public function sendsNothingOfTheDefaultLanguageTheUserMayNotAccess(): void
    {
        $this->logIn(7);

        $content = $this->renderHeader($this->pageModuleRequest(true, [0, 1]));

        $summaries = $this->summaries($content);
        $this->assertSame(['1'], array_column($summaries, 'language'));
        $this->assertMatchesRegularExpression('#^http://localhost/de/translated#', $summaries[0]['previewUri']);
        $this->assertMatchesRegularExpression('#[?&]shown=1(&|$)#', $summaries[0]['imageCheckUrl']);
        $this->assertStringNotContainsString('http://localhost/translated', $content);
        $this->assertStringNotContainsString('English', $content);
        $this->assertStringNotContainsString('languages=0', $content);
    }

    #[Test]
    public function rendersNothingWhenNoColumnIsAccessible(): void
    {
        $this->logIn(7);

        $this->assertSame('', trim($this->renderHeader($this->pageModuleRequest(true, [0]))));
    }

    private function logIn(int $backendUserUid): void
    {
        $this->setUpBackendUser($backendUserUid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
    }

    /**
     * TYPO3 13.4 keeps one selected language in the module data, with -1 for all languages; TYPO3 14.3 resolves
     * a list of languages into the page context.
     *
     * @param non-empty-list<int> $selection
     */
    private function pageModuleRequest(bool $comparison, array $selection): ServerRequestInterface
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withAttribute('route', new Route('/module/web/layout', ['_identifier' => 'web_layout', 'packageName' => 'typo3/cms-backend']));
        if (!class_exists(PageContextFactory::class)) {
            $translations = array_values(array_filter($selection, static fn(int $language): bool => $language > 0));
            $language = count($translations) > 1 ? -1 : ($translations[0] ?? 0);

            return $this->withBackendAttributes(
                $request
                    ->withQueryParams(['id' => 2])
                    ->withAttribute('moduleData', new ModuleData('web_layout', ['language' => $language, 'function' => $comparison ? 2 : 1])),
            );
        }

        $request = $request
            ->withQueryParams(['id' => 2, 'languages' => $selection])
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

    /**
     * @return list<array{id: string, language: string, languageTitle: string, previewUri: string, imageCheckUrl: string, contentFacts: array<int, mixed>}>
     */
    private function summaries(string $html): array
    {
        $document = new \DOMDocument();
        // The custom elements of the backend are no HTML 4 elements, which libxml reports as errors.
        $document->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
        $summaries = [];
        foreach ((new \DOMXPath($document))->query('//*[@data-a11y-page-summary]') ?: [] as $element) {
            if (!$element instanceof \DOMElement) {
                continue;
            }
            $providers = json_decode($element->getAttribute('data-issue-providers'), true, flags: JSON_THROW_ON_ERROR);
            $contentFacts = json_decode($element->getAttribute('data-content-facts'), true, flags: JSON_THROW_ON_ERROR);
            ksort($contentFacts);
            $summaries[] = [
                'id' => $element->getAttribute('id'),
                'language' => $element->getAttribute('data-language'),
                'languageTitle' => $element->getAttribute('data-language-title'),
                'previewUri' => $element->getAttribute('data-preview-uri'),
                'imageCheckUrl' => (string)($providers['image-check'] ?? ''),
                'contentFacts' => $contentFacts,
            ];
        }

        return $summaries;
    }
}
