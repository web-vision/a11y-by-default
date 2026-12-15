<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Controller;

use FGTCLB\A11yByDefault\Backend\ModuleLanguageSelectorInterface;
use FGTCLB\A11yByDefault\Controller\A11yController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Context\PageContextFactory;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The same expectations hold on TYPO3 13.4 and 14.3, only the way the selection reaches the module differs: the
 * module data "language" of 13.4, the query parameter "languages" and the page context of 14.3.
 */
final class A11yControllerLanguageSelectionTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Backend/ModuleLanguageSelection.csv');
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
    enabled: false
    languageId: 2
    base: /fr/
    locale: fr_FR.UTF-8
  -
    title: Spanish
    enabled: true
    languageId: 3
    base: /es/
    locale: es_ES.UTF-8
YAML, true);
        $this->get(Router::class)->addRoute('web_a11y_by_default', new Route('/module/web/a11y-by-default', [
            '_identifier' => 'web_a11y_by_default',
            'packageName' => 'fgtclb/a11y-by-default',
        ]));
    }

    /**
     * @return iterable<string, array{int, int, int|null, list<int>, int}>
     */
    public static function selections(): iterable
    {
        yield 'default language' => [1, 2, 0, [0, 1, 3], 0];
        yield 'translation' => [1, 2, 1, [0, 1, 3], 1];
        yield 'translation the admin may access' => [1, 2, 3, [0, 1, 3], 3];
        yield 'language not translated for the page' => [1, 6, 1, [0], 0];
        yield 'language disabled in the site' => [1, 2, 2, [0, 1, 3], 0];
        yield 'language the user may not access' => [6, 2, 3, [0, 1], 0];
        yield 'language unknown to the site' => [1, 2, 9, [0, 1, 3], 0];
        yield 'nothing selected' => [1, 2, null, [0, 1, 3], 0];
        // The same set on TYPO3 13.4 and 14.3: hidden and scheduled translations are offered, as the preview shows
        // them to backend users, translations existing only in a workspace are offered in that workspace only.
        yield 'hidden translation' => [1, 7, 1, [0, 1, 3], 1];
        yield 'scheduled translation' => [1, 7, 3, [0, 1, 3], 3];
        yield 'translation existing only in a workspace, live' => [1, 10, 1, [0], 0];
    }

    /**
     * @param list<int> $offered
     */
    #[Test]
    #[DataProvider('selections')]
    public function offersOnlyExistingEnabledAndAccessibleLanguagesAndFallsBackToTheDefaultLanguage(
        int $userId,
        int $pageId,
        ?int $requested,
        array $offered,
        int $expectedLanguage,
    ): void {
        $request = $this->moduleRequest($userId, $pageId, $requested);

        $selection = $this->get(ModuleLanguageSelectorInterface::class)->resolve($request, $pageId);

        $this->assertSame($offered, array_map(static fn($language): int => $language->id, $selection->offered));
        $this->assertSame($expectedLanguage, $selection->selectedId);
    }

    #[Test]
    public function offersATranslationExistingOnlyInAWorkspaceInThatWorkspace(): void
    {
        $request = $this->moduleRequest(1, 10, 1, workspaceId: 1);

        $selection = $this->get(ModuleLanguageSelectorInterface::class)->resolve($request, 10);

        $this->assertSame([0, 1], array_map(static fn($language): int => $language->id, $selection->offered));
        $this->assertSame(1, $selection->selectedId);
    }

    #[Test]
    public function showsNoSelectorForAPageWithoutTranslations(): void
    {
        $body = (string)$this->get(A11yController::class)->index($this->moduleRequest(1, 6, null))->getBody();

        $this->assertStringNotContainsString('a11yLanguage', $body);
        $this->assertStringNotContainsString('languages%5B0%5D=1', $body);
        $this->assertStringNotContainsString('language=1', $body);
        $this->assertStringContainsString('Scanned language: English', $body);
    }

    #[Test]
    public function offersTheTranslationInTheDocHeaderForATranslatedPage(): void
    {
        $body = (string)$this->get(A11yController::class)->index($this->moduleRequest(1, 2, null))->getBody();

        $this->assertMatchesRegularExpression('/(?:language|languages%5B0%5D)=1/', $body);
        $this->assertStringContainsString('Scanned language: English', $body);
    }

    #[Test]
    public function scansThePreviewAndListsTheImageDataOfTheSelectedLanguage(): void
    {
        $body = (string)$this->get(A11yController::class)->index($this->moduleRequest(1, 2, 1))->getBody();

        $this->assertStringContainsString('Scanned language: German', $body);
        $this->assertMatchesRegularExpression('#data-preview-uri="[^"]*/translated-de\?tx_a11ybydefault_scan=[0-9a-f]+"#', $body);
        $this->assertMatchesRegularExpression('/data-issue-providers="[^"]*languages=1&quot;/', $body);
    }

    #[Test]
    public function scansTheDefaultLanguageForAnInaccessibleLanguage(): void
    {
        $body = (string)$this->get(A11yController::class)->index($this->moduleRequest(6, 2, 3))->getBody();

        $this->assertStringContainsString('Scanned language: English', $body);
        $this->assertMatchesRegularExpression('#data-preview-uri="[^"]*/translated\?tx_a11ybydefault_scan=[0-9a-f]+"#', $body);
        $this->assertMatchesRegularExpression('/data-issue-providers="[^"]*languages=0&quot;/', $body);
    }

    #[Test]
    public function usesTheSelectionStoredForTheUser(): void
    {
        $moduleData = $this->get(ModuleProvider::class)->getModule('web_a11y_by_default')?->getDefaultModuleData();
        // The middleware stores a language selected in the module data of the user; TYPO3 14 keeps it per page in
        // the shared page preferences of the user instead.
        $this->assertArrayHasKey('language', $moduleData ?? []);

        $request = $this->moduleRequest(1, 2, null, 1);

        $this->assertSame(
            1,
            $this->get(ModuleLanguageSelectorInterface::class)->resolve($request, 2)->selectedId,
        );
    }

    /**
     * @param int|null $stored the language an earlier request stored for the user: TYPO3 13.4 hands it in as module
     *        data, on TYPO3 14.3 an earlier request with "languages" stores it in the page preferences of the user
     */
    private function moduleRequest(int $userId, int $pageId, ?int $requested, ?int $stored = null, int $workspaceId = 0): ServerRequest
    {
        $this->setUpBackendUser($userId);
        $GLOBALS['BE_USER']->workspace = $workspaceId;
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $route = new Route('/module/web/a11y-by-default', [
            '_identifier' => 'web_a11y_by_default',
            'packageName' => 'fgtclb/a11y-by-default',
        ]);

        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['id' => $pageId])
            ->withAttribute('route', $route)
            ->withAttribute('site', $site)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));

        if (!class_exists(PageContextFactory::class)) {
            return $request->withAttribute(
                'moduleData',
                new ModuleData('web_a11y_by_default', ['language' => $requested ?? $stored ?? 0]),
            );
        }

        $request = $request->withAttribute('moduleData', new ModuleData('web_a11y_by_default', []));
        if ($stored !== null) {
            $this->get(PageContextFactory::class)->createFromRequest(
                $request->withQueryParams(['id' => $pageId, 'languages' => [$stored]]),
                $pageId,
                $GLOBALS['BE_USER'],
            );
        }
        if ($requested !== null) {
            $request = $request->withQueryParams(['id' => $pageId, 'languages' => [$requested]]);
        }

        return $request->withAttribute(
            'pageContext',
            $this->get(PageContextFactory::class)->createFromRequest($request, $pageId, $GLOBALS['BE_USER']),
        );
    }
}
