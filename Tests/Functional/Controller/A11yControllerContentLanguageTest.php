<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Controller;

use FGTCLB\A11yByDefault\Controller\A11yController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Context\PageContextFactory;
use TYPO3\CMS\Backend\Module\ModuleData;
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
 * The module hands the scan the content of the language it scans, as the page module does: the elements of that
 * language and of "all languages", and for a language falling back to the default language the default elements
 * without a visible translation.
 */
final class A11yControllerContentLanguageTest extends FunctionalTestCase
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
        $this->get(Router::class)->addRoute('web_a11y_by_default', new Route('/module/web/a11y-by-default', [
            '_identifier' => 'web_a11y_by_default',
            'packageName' => 'fgtclb/a11y-by-default',
        ]));
    }

    /**
     * @return iterable<string, array{int, list<int>, list<string>}>
     */
    public static function scannedLanguages(): iterable
    {
        yield 'default language' => [
            0,
            [10, 12, 13, 15],
            ['Alt default only', 'Alt default translated', 'Alt default with hidden translation'],
        ];
        // "strict": the preview leaves out default content without a translation.
        yield 'translation, strict' => [1, [11, 12], ['Alt Deutsch']];
        // "fallback": the preview shows default content without a translation, a hidden translation included.
        yield 'translation, fallback' => [
            2,
            [12, 13, 14, 15],
            ['Alt default only', 'Alt default with hidden translation', 'Alt français'],
        ];
    }

    /**
     * @param list<int> $expectedUids
     * @param list<string> $expectedAlternatives
     */
    #[Test]
    #[DataProvider('scannedLanguages')]
    public function handsTheScanTheContentOfTheSelectedLanguageOnly(
        int $language,
        array $expectedUids,
        array $expectedAlternatives,
    ): void {
        $body = (string)$this->get(A11yController::class)->index($this->moduleRequest($language))->getBody();

        $facts = $this->decodeAttribute($body, 'data-content-facts');
        $alternatives = [];
        foreach ($facts as $elementFacts) {
            foreach ($elementFacts['images'] as $image) {
                $alternatives[] = $image['alternative'];
            }
        }
        sort($alternatives);
        $factUids = array_keys($facts);
        sort($factUids);
        $metadataUids = array_map(
            static fn(array $element): int => $element['uid'],
            $this->decodeAttribute($body, 'data-content-metadata'),
        );
        sort($metadataUids);
        $this->assertSame($expectedUids, $factUids);
        $this->assertSame($expectedUids, $metadataUids);
        $this->assertSame($expectedAlternatives, $alternatives);
    }

    private function moduleRequest(int $language): ServerRequest
    {
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['id' => 2])
            ->withAttribute('route', new Route('/module/web/a11y-by-default', [
                '_identifier' => 'web_a11y_by_default',
                'packageName' => 'fgtclb/a11y-by-default',
            ]))
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByRootPageId(1))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));

        if (!class_exists(PageContextFactory::class)) {
            return $request->withAttribute('moduleData', new ModuleData('web_a11y_by_default', ['language' => $language]));
        }

        $request = $request
            ->withAttribute('moduleData', new ModuleData('web_a11y_by_default', []))
            ->withQueryParams(['id' => 2, 'languages' => [$language]]);

        return $request->withAttribute(
            'pageContext',
            $this->get(PageContextFactory::class)->createFromRequest($request, 2, $GLOBALS['BE_USER']),
        );
    }

    /**
     * @return array<array-key, mixed>
     */
    private function decodeAttribute(string $html, string $name): array
    {
        if (preg_match('#' . preg_quote($name, '#') . '="([^"]*)"#', $html, $matches) !== 1) {
            $this->fail(sprintf('Attribute "%s" is missing.', $name));
        }

        return json_decode(html_entity_decode($matches[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
    }
}
