<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\EventListener;

use FGTCLB\FileRequiredAttributes\Event\PostRequiredFieldCheckEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Runs with fgtclb/file-required-attributes loaded and the alternative text registered as required for
 * images; skipped where that extension is not installed.
 */
final class SkipRequiredAlternativeForDecorativeReferenceTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'filelist',
        'filemetadata',
    ];

    protected array $testExtensionsToLoad = [
        'a11y_by_default',
        'fgtclb/file-required-attributes',
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Extensions/test_required_alternative',
    ];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Images/dummy.jpg' => 'fileadmin/dummy.jpg',
    ];

    public static function setUpBeforeClass(): void
    {
        if (!class_exists(PostRequiredFieldCheckEvent::class)) {
            self::markTestSkipped('fgtclb/file-required-attributes is not installed.');
        }

        parent::setUpBeforeClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/decorative_required_alternative.csv');
        $this->setUpBackendUser(1);
    }

    #[Test]
    #[DataProvider('newReferenceDataProvider')]
    public function newReferenceStaysVisibleOnlyWhenItIsDecorative(int $decorative, int $expectedHidden): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(
            [
                'sys_file_reference' => [
                    'NEW1' => [
                        'pid' => 1,
                        'uid_local' => 1,
                        'uid_foreign' => 1,
                        'tablenames' => 'pages',
                        'fieldname' => 'media',
                        'tx_a11ybydefault_decorative' => $decorative,
                    ],
                ],
            ],
            [],
        );
        $dataHandler->process_datamap();

        $this->assertSame([], $dataHandler->errorLog);
        $this->assertSame($expectedHidden, $this->fetchHidden((int)$dataHandler->substNEWwithIDs['NEW1']));
    }

    public static function newReferenceDataProvider(): \Generator
    {
        yield 'decorative reference without alternative text stays visible' => [
            'decorative' => 1,
            'expectedHidden' => 0,
        ];
        yield 'reference without alternative text is hidden' => [
            'decorative' => 0,
            'expectedHidden' => 1,
        ];
    }

    #[Test]
    public function toggleOffInTheDatamapHidesAReferenceThatWasDecorativeBefore(): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(
            ['sys_file_reference' => [10 => ['tx_a11ybydefault_decorative' => 0]]],
            [],
        );
        $dataHandler->process_datamap();

        $this->assertSame(1, $this->fetchHidden(10));
    }

    #[Test]
    public function partialDatamapWithoutTheToggleKeepsAStoredDecorativeReferenceVisible(): void
    {
        $event = new PostRequiredFieldCheckEvent([], ['alternative']);
        if (!method_exists($event, 'getRecordId')) {
            $this->markTestSkipped('The installed fgtclb/file-required-attributes does not tell the id of the reference.');
        }

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['sys_file_reference' => [10 => ['sorting_foreign' => 5]]], []);
        $dataHandler->process_datamap();

        $this->assertSame(0, $this->fetchHidden(10));
    }

    #[Test]
    public function partialDatamapWithoutTheToggleHidesAStoredReferenceThatIsNotDecorative(): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['sys_file_reference' => [11 => ['sorting_foreign' => 5]]], []);
        $dataHandler->process_datamap();

        $this->assertSame(1, $this->fetchHidden(11));
    }

    #[Test]
    public function onlyTheAlternativeTextIsTakenOutOfTheRequiredColumns(): void
    {
        $event = new PostRequiredFieldCheckEvent(
            ['tx_a11ybydefault_decorative' => 1],
            ['copyright', 'alternative'],
        );

        $this->get(EventDispatcherInterface::class)->dispatch($event);

        $this->assertSame(['copyright'], $event->getRequiredColumns());
    }

    #[Test]
    public function aReferenceThatIsNotDecorativeKeepsEveryRequiredColumn(): void
    {
        $event = new PostRequiredFieldCheckEvent(
            ['tx_a11ybydefault_decorative' => 0],
            ['copyright', 'alternative'],
        );

        $this->get(EventDispatcherInterface::class)->dispatch($event);

        $this->assertSame(['copyright', 'alternative'], $event->getRequiredColumns());
    }

    private function fetchHidden(int $referenceUid): int
    {
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable('sys_file_reference');
        $queryBuilder->getRestrictions()->removeAll();

        return (int)$queryBuilder
            ->select('hidden')
            ->from('sys_file_reference')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($referenceUid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchOne();
    }
}
