<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Controller;

use FGTCLB\A11yByDefault\Controller\PageIssuesController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * A translation with `fallbackType: fallback` renders the content elements of the default language that have no
 * translation in it, so their images are on the scanned page and their findings belong to its list. Content
 * elements rendered from their translation are not, and the other fallback types render no default language content.
 */
final class PageIssuesFallbackLanguageTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/ImageCheck/Images/dummy.jpg' => 'fileadmin/dummy.jpg',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/ImageCheck/Database/PageReportScenario.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/ImageCheck/Database/PageIssuesFallbackScenario.csv');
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
    fallbackType: fallback
    fallbacks: '0'
  -
    title: French
    enabled: true
    languageId: 2
    base: /fr/
    locale: fr_FR.UTF-8
    fallbackType: strict
  -
    title: Spanish
    enabled: true
    languageId: 3
    base: /es/
    locale: es_ES.UTF-8
    fallbackType: free
YAML, true);
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    /**
     * @return iterable<string, array{string, list<int>, list<int>, int|null}>
     */
    public static function languages(): iterable
    {
        // 72 has no translation, 73 only a hidden one: the page in German shows both from the default language.
        yield 'translation with fallback' => ['1', [71, 72, 73, 74, 75], [72, 73], 2];
        yield 'translation in strict mode' => ['2', [75, 76], [], 5];
        yield 'translation in free mode' => ['3', [75], [], 6];
        yield 'default language' => ['0', [70, 72, 73, 75], [], 3];
        yield 'default language and translation with fallback' => ['0,1', [70, 71, 72, 73, 74, 75], [], 1];
    }

    /**
     * @param list<int> $expectedRecords
     * @param list<int> $expectedFromDefaultLanguage
     */
    #[Test]
    #[DataProvider('languages')]
    public function listsTheDefaultLanguageImagesTheTranslationRendersAsTheirOwn(
        string $languages,
        array $expectedRecords,
        array $expectedFromDefaultLanguage,
        ?int $expectedOtherLanguages,
    ): void {
        $issues = $this->issues($languages);

        $records = [];
        $fromDefaultLanguage = [];
        $otherLanguages = null;
        foreach ($issues as $issue) {
            if ($issue['id'] === 'image-check/other-languages') {
                $otherLanguages = $issue['count'];
            }
            foreach ($issue['nodes'] as $node) {
                $records[] = $node['record']['uid'];
                if ($node['imageCheck']['fromDefaultLanguage']) {
                    $fromDefaultLanguage[] = $node['record']['uid'];
                }
            }
        }
        sort($records);
        sort($fromDefaultLanguage);

        $this->assertSame($expectedRecords, $records);
        $this->assertSame($expectedFromDefaultLanguage, $fromDefaultLanguage);
        $this->assertSame($expectedOtherLanguages, $otherLanguages);
    }

    #[Test]
    public function marksTheFindingOfTheDefaultLanguageRecordAndLetsTheEditorFixItThere(): void
    {
        $issues = $this->issues('1');

        $finding = null;
        foreach ($issues as $issue) {
            foreach ($issue['nodes'] as $node) {
                if ($node['record']['uid'] === 72) {
                    $finding = ['issue' => $issue, 'node' => $node];
                }
            }
        }

        $this->assertNotNull($finding);
        // The image data checks judge the stored texts of the default language record, so the image text rules of
        // the scan, which they replace, lose nothing.
        $this->assertSame('image-check/redundant-alt-title', $finding['issue']['id']);
        $this->assertStringEndsWith(
            '(Comes from the default language record, no visible translation exists. Fix it there.)',
            $finding['issue']['description'],
        );
        $this->assertSame(['table' => 'tt_content', 'uid' => 72], $finding['node']['record']);
        $this->assertSame(0, $finding['node']['imageCheck']['languageUid']);
        $this->assertTrue($finding['node']['imageCheck']['editable']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function issues(string $languages): array
    {
        $response = $this->get(PageIssuesController::class)->issuesAction(
            (new ServerRequest())->withQueryParams(['id' => 7, 'languages' => $languages]),
        );
        $this->assertSame(200, $response->getStatusCode());

        return json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}
