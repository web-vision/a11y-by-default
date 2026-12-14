<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\ImageCheck\PageCheck\CollectedReference;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageImageReferenceCollector;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageImageReferenceCollectorTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'a11y_by_default',
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Extensions/test_inline_items',
    ];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/ImageCheck/Images/dummy.jpg' => 'fileadmin/dummy.jpg',
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/ImageCheck/Files/document.txt' => 'fileadmin/document.txt',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/ImageCheck/Database/PageCheckCollectorScenario.csv');
        $this->setUpBackendUser(1);
        // BackendUtility translates CType labels and needs the language service a real backend request has.
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($GLOBALS['BE_USER']);
    }

    /**
     * @return array<int, CollectedReference> keyed by sys_file_reference uid
     */
    private function collect(int $pageId = 1): array
    {
        $byReference = [];
        foreach ($this->get(PageImageReferenceCollector::class)->collect($pageId, 0) as $reference) {
            $byReference[$reference->fileReference->getUid()] = $reference;
        }

        return $byReference;
    }

    #[Test]
    public function collectsImageReferencesOfContentElementsOnThePage(): void
    {
        $reference = $this->collect()[1];

        $this->assertSame(10, $reference->contentElementUid);
        $this->assertSame('Visible image', $reference->contentElementTitle);
        $this->assertSame('tt_content', $reference->recordTable);
        $this->assertSame(10, $reference->recordUid);
        $this->assertFalse($reference->hidden);
        $this->assertNull($reference->itemTitle);
    }

    #[Test]
    public function includesHiddenContentElementsAndFlagsThem(): void
    {
        $this->assertTrue($this->collect()[2]->hidden);
    }

    #[Test]
    public function skipsDeletedContentElements(): void
    {
        $this->assertArrayNotHasKey(3, $this->collect());
    }

    #[Test]
    public function collectsImagesOfInlineItemsAndAttributesThemToTheParent(): void
    {
        $references = $this->collect();

        $this->assertSame(13, $references[4]->contentElementUid);
        $this->assertSame('tx_testinlineitems_item', $references[4]->recordTable);
        $this->assertSame(1, $references[4]->recordUid);
        $this->assertSame('Slide 1', $references[4]->itemTitle);
        $this->assertFalse($references[4]->hidden);
        $this->assertTrue($references[5]->hidden, 'hidden item is included and flagged');
    }

    #[Test]
    public function collectsTranslatedContentElementsWithTheirOwnLanguage(): void
    {
        $references = $this->collect();

        $this->assertSame(1, $references[6]->languageUid);
        $this->assertSame(-1, $references[7]->languageUid);
    }

    #[Test]
    public function skipsMissingFilesAndNonImages(): void
    {
        $references = $this->collect();

        $this->assertArrayNotHasKey(8, $references, 'text/plain is not an image');
        $this->assertArrayNotHasKey(9, $references, 'sys_file.missing = 1');
    }

    #[Test]
    public function onlyLooksAtTheRequestedPage(): void
    {
        $this->assertArrayNotHasKey(10, $this->collect(1));
        $this->assertSame([10, 11], array_keys($this->collect(2)));
    }

    #[Test]
    public function keepsInlineItemsOfAContentElementMovedInTheWorkspace(): void
    {
        $collector = $this->get(PageImageReferenceCollector::class);
        $byReference = [];
        foreach ($collector->collect(1, 1) as $reference) {
            $byReference[$reference->fileReference->getUid()] = $reference;
        }

        $this->assertArrayHasKey(11, $byReference);
        $this->assertSame(30, $byReference[11]->contentElementUid, 'attributed to the live uid, not the move pointer');
        $this->assertSame(3, $byReference[11]->recordUid);
        $this->assertSame('Moved slide', $byReference[11]->itemTitle);

        $liveReferences = array_map(
            static fn(CollectedReference $reference): int => $reference->fileReference->getUid(),
            $collector->collect(1, 0)
        );
        $this->assertNotContains(11, $liveReferences);
    }

    #[Test]
    public function doesNotFollowInlineRelationsToNestedContentElements(): void
    {
        $uids = array_map(
            static fn(CollectedReference $reference): int => $reference->fileReference->getUid(),
            $this->get(PageImageReferenceCollector::class)->collect(1, 0)
        );

        $this->assertContains(12, $uids, 'the nested element is found by the pid query');
        $this->assertSame(array_values(array_unique($uids)), $uids, 'no reference is listed twice');
    }

    #[Test]
    public function returnsNothingForAPageWithoutContent(): void
    {
        $this->assertSame([], $this->get(PageImageReferenceCollector::class)->collect(999, 0));
    }
}
