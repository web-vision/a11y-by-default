<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageCheckService;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageImageReferenceCollector;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\ReferenceHintsBuilder;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The findings box reads references through the collector, the hints and badges of a reference through the
 * resource factory: both have to judge a translated reference against the same metadata.
 */
final class ReferenceHintsTranslationTest extends FunctionalTestCase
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
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($GLOBALS['BE_USER']);
    }

    #[Test]
    public function hintsUseTheTranslatedMetadataForAReferenceWithoutAltText(): void
    {
        // Reference 6: NULL alt text, language 1, the metadata translation has an alt text.
        $this->assertNull($this->get(ReferenceHintsBuilder::class)->build(6, 1, 1, $GLOBALS['LANG']));
        $this->assertSame([], $this->pageFindings()[6] ?? []);
    }

    #[Test]
    public function hintsAndBoxAgreeWhenTheMetadataTranslationHasNoAltText(): void
    {
        // Reference 5: NULL alt text, language 1, the metadata translation is empty.
        $hints = $this->get(ReferenceHintsBuilder::class)->build(5, 1, 1, $GLOBALS['LANG']);

        $this->assertNotNull($hints);
        $this->assertContains('missing-alt-text', $this->pageFindings()[5] ?? []);
    }

    #[Test]
    public function hintsAndBoxAgreeWithoutAMetadataTranslation(): void
    {
        // Reference 7: NULL alt text, language 1, no metadata translation: the default language is shown.
        $this->assertNull($this->get(ReferenceHintsBuilder::class)->build(7, 1, 1, $GLOBALS['LANG']));
        $this->assertSame([], $this->pageFindings()[7] ?? []);
    }

    /**
     * @return array<int, list<string>> check identifiers keyed by sys_file_reference uid
     */
    private function pageFindings(): array
    {
        $references = $this->get(PageImageReferenceCollector::class)->collect(1, 0);
        $report = $this->get(PageCheckService::class)->check(1, $references);

        $byReference = [];
        foreach ($report->findings as $finding) {
            $byReference[$finding->reference->fileReference->getUid()][] = $finding->result->checkIdentifier;
        }

        return $byReference;
    }
}
