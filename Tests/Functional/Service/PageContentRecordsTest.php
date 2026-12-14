<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Service;

use FGTCLB\A11yByDefault\Service\PageContentRecords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageContentRecordsTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Backend/PageModuleLanguages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Backend/PageLayoutContentFactsLanguages.csv');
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
    }

    /**
     * @return iterable<string, array{int, list<int>}>
     */
    public static function languages(): iterable
    {
        yield 'default language' => [0, [10, 12, 13, 15]];
        yield 'translation, strict' => [1, [11, 12]];
        // The hidden translation 16 leaves its default element 15 in place.
        yield 'translation, fallback' => [2, [12, 13, 14, 15]];
        yield 'language without content' => [3, [12]];
    }

    /**
     * @param list<int> $expectedUids
     */
    #[Test]
    #[DataProvider('languages')]
    public function returnsTheContentElementsTheRenderedPageOfTheLanguageShows(int $language, array $expectedUids): void
    {
        $rows = $this->get(PageContentRecords::class)->contentElementsOf(2, $language);

        $uids = array_map(static fn(array $row): int => (int)$row['uid'], $rows);
        sort($uids);
        $this->assertSame($expectedUids, $uids);
    }
}
