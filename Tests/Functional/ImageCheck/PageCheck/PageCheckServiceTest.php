<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\ImageCheck\PageCheck\CollectedReference;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageCheckService;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageImageReferenceCollector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageCheckServiceTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'a11y_by_default',
    ];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/ImageCheck/Images/dummy.jpg' => 'fileadmin/dummy.jpg',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/ImageCheck/Database/PageCheckServiceScenario.csv');
        $this->setUpBackendUser(1);
        // BackendUtility translates CType labels and needs the language service a real backend request has.
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($GLOBALS['BE_USER']);
    }

    /**
     * @return array<int, list<string>> check identifiers keyed by sys_file_reference uid
     */
    private function findingsByReference(): array
    {
        $references = $this->get(PageImageReferenceCollector::class)->collect(1, 0);
        $report = $this->get(PageCheckService::class)->check(1, $references);

        $byReference = [];
        foreach ($report->findings as $finding) {
            $byReference[$finding->reference->fileReference->getUid()][] = $finding->result->checkIdentifier;
        }

        return $byReference;
    }

    #[Test]
    public function collectsAllReferencesInAllLanguages(): void
    {
        $uids = array_map(
            static fn(CollectedReference $reference): int => $reference->fileReference->getUid(),
            $this->get(PageImageReferenceCollector::class)->collect(1, 0)
        );

        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8, 9], $uids);
    }

    #[Test]
    public function decorativeImageHasNoFindings(): void
    {
        $this->assertArrayNotHasKey(1, $this->findingsByReference());
    }

    #[Test]
    public function usesTheMetadataAltTextWhenTheReferenceValueIsNull(): void
    {
        $this->assertNotContains('missing-alt-text', $this->findingsByReference()[2] ?? []);
    }

    #[Test]
    public function reportsAnEmptyReferenceAltTextAsMissing(): void
    {
        $this->assertContains('missing-alt-text', $this->findingsByReference()[3] ?? []);
    }

    #[Test]
    public function reportsAltTextEqualToTitle(): void
    {
        $this->assertContains('redundant-alt-title', $this->findingsByReference()[4] ?? []);
    }

    #[Test]
    public function judgesATranslatedReferenceAgainstTheTranslatedMetadata(): void
    {
        $this->assertContains('missing-alt-text', $this->findingsByReference()[5] ?? []);
    }

    #[Test]
    public function usesTheTranslatedMetadataAltTextWhenTheReferenceValueIsNull(): void
    {
        $this->assertNotContains('missing-alt-text', $this->findingsByReference()[6] ?? []);
    }

    #[Test]
    public function fallsBackToTheDefaultMetadataWithoutAMetadataTranslation(): void
    {
        $this->assertNotContains('missing-alt-text', $this->findingsByReference()[7] ?? []);
    }

    #[Test]
    public function aDecorativeReferenceHasNoFindingsEvenWithAnAltTextThatWouldBeReported(): void
    {
        $this->assertArrayNotHasKey(8, $this->findingsByReference());
    }

    /**
     * @return \Generator<string, array{fileNameCheck: string}>
     */
    public static function fileNameCheckSwitch(): \Generator
    {
        yield 'file name check off' => ['fileNameCheck' => '0'];
        yield 'file name check on' => ['fileNameCheck' => '1'];
    }

    #[Test]
    #[DataProvider('fileNameCheckSwitch')]
    public function theFileNameCheckSwitchDoesNotAffectACameraFileNameAsAltText(string $fileNameCheck): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['a11y_by_default']['features']['fileNameCheck'] = $fileNameCheck;

        $this->assertSame(['suspicious-alt-text'], $this->findingsByReference()[9] ?? []);
    }
}
