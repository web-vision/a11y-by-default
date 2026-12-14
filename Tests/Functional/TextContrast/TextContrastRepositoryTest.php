<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\TextContrast;

use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Box;
use FGTCLB\A11yByDefault\TextContrast\Measurement\LineMeasurement;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Rgb;
use FGTCLB\A11yByDefault\TextContrast\TextContrastAnalysis;
use FGTCLB\A11yByDefault\TextContrast\TextContrastRepository;
use FGTCLB\A11yByDefault\TextContrast\TextLine;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class TextContrastRepositoryTest extends FunctionalTestCase
{
    private const TABLE = 'tx_a11ybydefault_text_contrast';

    protected array $testExtensionsToLoad = [
        'a11y_by_default',
    ];

    private function repository(): TextContrastRepository
    {
        return $this->get(TextContrastRepository::class);
    }

    private function analysis(int $fileUid = 7, CheckSeverity $severity = CheckSeverity::WARNING, string $sha1 = ''): TextContrastAnalysis
    {
        return new TextContrastAnalysis(
            $fileUid,
            $sha1 !== '' ? $sha1 : str_repeat('a', 40),
            1700000000,
            $severity,
            'anthropic',
            'claude-test',
            1700000100,
            800,
            600,
            [
                new TextLine(
                    'Hello',
                    new Box(10, 10, 100, 40),
                    new Rgb(255, 255, 255),
                    false,
                    new LineMeasurement(2.5, 3.1, 0.4, 5),
                    null,
                    $severity,
                ),
            ],
        );
    }

    private function countRows(): int
    {
        return (int)$this->get(ConnectionPool::class)
            ->getConnectionForTable(self::TABLE)
            ->count('*', self::TABLE, []);
    }

    #[Test]
    public function saveAndFindRoundTrip(): void
    {
        $analysis = $this->analysis();

        $this->repository()->save($analysis);
        $found = $this->repository()->findByFileUid(7);

        $this->assertNotNull($found);
        $this->assertSame(7, $found->fileUid);
        $this->assertSame(str_repeat('a', 40), $found->sha1);
        $this->assertSame(1700000000, $found->fileModificationTime);
        $this->assertSame(CheckSeverity::WARNING, $found->severity);
        $this->assertSame($analysis->detailsToArray(), $found->detailsToArray());
    }

    #[Test]
    public function saveTwiceKeepsOneRowWithLatestData(): void
    {
        $this->repository()->save($this->analysis(7, CheckSeverity::WARNING));
        $this->repository()->save($this->analysis(7, CheckSeverity::OK));

        $this->assertSame(1, $this->countRows());
        $this->assertSame(CheckSeverity::OK, $this->repository()->findByFileUid(7)?->severity);
    }

    #[Test]
    public function findByFileUidReturnsTheRowOfThatFile(): void
    {
        $this->repository()->save($this->analysis(7, CheckSeverity::WARNING, str_repeat('a', 40)));
        $this->repository()->save($this->analysis(8, CheckSeverity::OK, str_repeat('b', 40)));

        $this->assertSame(str_repeat('a', 40), $this->repository()->findByFileUid(7)?->sha1);
        $this->assertSame(str_repeat('b', 40), $this->repository()->findByFileUid(8)?->sha1);
    }

    #[Test]
    public function saveOnlyTouchesTheRowOfThatFile(): void
    {
        $this->repository()->save($this->analysis(7, CheckSeverity::WARNING));
        $this->repository()->save($this->analysis(8, CheckSeverity::WARNING));
        $this->repository()->save($this->analysis(7, CheckSeverity::OK));

        $this->assertSame(2, $this->countRows());
        $this->assertSame(CheckSeverity::OK, $this->repository()->findByFileUid(7)?->severity);
        $this->assertSame(CheckSeverity::WARNING, $this->repository()->findByFileUid(8)?->severity);
    }

    /**
     * SQLite reports the rows an UPDATE found, so the second save ends in the
     * first UPDATE here; on MySQL/MariaDB it takes the unique violation path,
     * which savesWhenAnotherSaveInsertedTheRowFirst covers on every platform.
     */
    #[Test]
    public function saveTwiceWithIdenticalDataKeepsOneRow(): void
    {
        $this->repository()->save($this->analysis());
        $this->repository()->save($this->analysis());

        $this->assertSame(1, $this->countRows());
        $this->assertNotNull($this->repository()->findByFileUid(7));
    }

    /**
     * A second save of the same file inserts its row between this save's
     * UPDATE, which found nothing, and its INSERT. The INSERT then hits the
     * unique key, and only the UPDATE after it stores this result.
     */
    #[Test]
    public function savesWhenAnotherSaveInsertedTheRowFirst(): void
    {
        $realPool = $this->get(ConnectionPool::class);
        $competitorInserted = false;
        $pool = $this->createMock(ConnectionPool::class);
        $pool->method('getQueryBuilderForTable')->willReturnCallback($realPool->getQueryBuilderForTable(...));
        $pool->method('getConnectionForTable')->willReturnCallback(
            static function (string $table) use ($realPool, &$competitorInserted): Connection {
                $connection = $realPool->getConnectionForTable($table);
                if (!$competitorInserted) {
                    $competitorInserted = true;
                    $connection->insert($table, [
                        'file_uid' => 7,
                        'sha1' => str_repeat('c', 40),
                        'file_mtime' => 1,
                        'severity' => 'ok',
                        'details' => '{}',
                        'tstamp' => 1,
                    ]);
                }

                return $connection;
            }
        );

        (new TextContrastRepository($pool, new NullLogger()))->save($this->analysis(7, CheckSeverity::WARNING));

        $this->assertTrue($competitorInserted);
        $this->assertSame(1, $this->countRows());
        $found = $this->repository()->findByFileUid(7);
        $this->assertSame(str_repeat('a', 40), $found?->sha1);
        $this->assertSame(CheckSeverity::WARNING, $found->severity);
    }

    #[Test]
    public function findByFileUidReturnsNullWhenMissing(): void
    {
        $this->assertNull($this->repository()->findByFileUid(999));
    }

    #[Test]
    public function findByFileUidReturnsNullForCorruptRow(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable(self::TABLE)->insert(self::TABLE, [
            'file_uid' => 8,
            'sha1' => str_repeat('b', 40),
            'file_mtime' => 1,
            'severity' => 'warning',
            'details' => 'not json',
            'tstamp' => 1,
        ]);

        $this->assertNull($this->repository()->findByFileUid(8));
    }
}
