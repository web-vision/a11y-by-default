<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\TextContrast;

use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Box;
use FGTCLB\A11yByDefault\TextContrast\Measurement\LineMeasurement;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Rgb;
use FGTCLB\A11yByDefault\TextContrast\TextContrastAnalysis;
use FGTCLB\A11yByDefault\TextContrast\TextLine;
use FGTCLB\A11yByDefault\TextContrast\UnmeasurableReason;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TextContrastAnalysisTest extends UnitTestCase
{
    #[Test]
    public function roundTripsThroughRow(): void
    {
        $analysis = $this->analysis([
            $this->measured(2.5, CheckSeverity::WARNING),
            new TextLine('Logo', new Box(0, 0, 50, 20), null, true, null, UnmeasurableReason::NO_GLYPHS, CheckSeverity::OK),
        ], CheckSeverity::WARNING);

        $row = [
            'file_uid' => 7,
            'sha1' => 'abc',
            'file_mtime' => 1700000000,
            'severity' => 'warning',
            'details' => json_encode($analysis->detailsToArray(), JSON_THROW_ON_ERROR),
        ];

        $this->assertEquals($analysis, TextContrastAnalysis::fromRow($row));
    }

    #[Test]
    public function fromRowAcceptsStringColumnsAsDatabasesReturnThem(): void
    {
        $analysis = $this->analysis([]);
        $row = [
            'file_uid' => '7',
            'sha1' => 'abc',
            'file_mtime' => '1700000000',
            'severity' => 'info',
            'details' => json_encode($analysis->detailsToArray(), JSON_THROW_ON_ERROR),
        ];

        $this->assertEquals($analysis, TextContrastAnalysis::fromRow($row));
    }

    #[Test]
    public function fromRowSkipsBrokenLines(): void
    {
        $details = $this->analysis([$this->measured(5.0, CheckSeverity::OK)])->detailsToArray();
        $details['lines'][] = ['text' => 'broken'];

        $analysis = TextContrastAnalysis::fromRow([
            'file_uid' => 7,
            'sha1' => 'abc',
            'file_mtime' => 1700000000,
            'severity' => 'info',
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
        ]);

        $this->assertCount(1, $analysis->lines);
    }

    #[Test]
    public function fromRowRejectsCorruptDetails(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionCode(1797261004);

        TextContrastAnalysis::fromRow([
            'file_uid' => 7,
            'sha1' => 'abc',
            'file_mtime' => 1,
            'severity' => 'info',
            'details' => '{not json',
        ]);
    }

    #[Test]
    public function fromRowRejectsUnknownSeverity(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionCode(1797261004);

        TextContrastAnalysis::fromRow([
            'file_uid' => 7,
            'sha1' => 'abc',
            'file_mtime' => 1,
            'severity' => 'bogus',
            'details' => '{}',
        ]);
    }

    #[Test]
    public function isCurrentForComparesSha1(): void
    {
        $analysis = $this->analysis([]);

        $this->assertTrue($analysis->isCurrentFor($this->file('abc', 1)));
        $this->assertFalse($analysis->isCurrentFor($this->file('def', 1700000000)));
    }

    #[Test]
    public function isCurrentForFallsBackToModificationTimeWithoutSha1(): void
    {
        $analysis = $this->analysis([]);

        $this->assertTrue($analysis->isCurrentFor($this->file('', 1700000000)));
        $this->assertFalse($analysis->isCurrentFor($this->file('', 1700000001)));
    }

    #[Test]
    public function weakestRatioIgnoresLogos(): void
    {
        $logo = new TextLine('Logo', new Box(0, 0, 50, 20), new Rgb(0, 0, 0), true, new LineMeasurement(1.1, 1.1, 1.0, 0), null, CheckSeverity::OK);
        $analysis = $this->analysis([$logo, $this->measured(3.7, CheckSeverity::INFO), $this->measured(6.0, CheckSeverity::OK)]);

        $this->assertSame(3.7, $analysis->weakestRatio());
    }

    #[Test]
    public function weakestRatioIsNullWithoutMeasuredLines(): void
    {
        $this->assertNull($this->analysis([])->weakestRatio());
    }

    #[Test]
    public function weakestRatioIsNullWhenOnlyAnUnmeasurableLineCarriesTheOverallLevel(): void
    {
        $unmeasurable = new TextLine('Line', new Box(0, 0, 100, 20), null, false, null, UnmeasurableReason::NO_COLOR, CheckSeverity::INFO);
        $analysis = $this->analysis([$unmeasurable, $this->measured(8.0, CheckSeverity::OK)]);

        $this->assertNull($analysis->weakestRatio());
    }

    #[Test]
    public function weakestRatioSkipsMeasuredLinesAboveTheOverallLevel(): void
    {
        $analysis = $this->analysis([$this->measured(8.0, CheckSeverity::OK), $this->measured(3.5, CheckSeverity::INFO)]);

        $this->assertSame(3.5, $analysis->weakestRatio());
    }

    #[Test]
    public function weakestRatioOfAWarningComesFromTheWarningLines(): void
    {
        $analysis = $this->analysis(
            [$this->measured(3.5, CheckSeverity::INFO), $this->measured(1.2, CheckSeverity::WARNING)],
            CheckSeverity::WARNING,
        );

        $this->assertSame(1.2, $analysis->weakestRatio());
        $this->assertSame(1, $analysis->countAtOverallLevel());
    }

    #[Test]
    public function countAtOverallLevelCountsOnlyThatLevel(): void
    {
        $analysis = $this->analysis([
            $this->measured(2.0, CheckSeverity::WARNING),
            $this->measured(4.0, CheckSeverity::INFO),
            $this->measured(4.1, CheckSeverity::INFO),
        ], CheckSeverity::WARNING);

        $this->assertSame(1, $analysis->countAtOverallLevel());
    }

    #[Test]
    public function countAtOverallLevelLeavesOutUnmeasurableLinesWhenARatioIsQuoted(): void
    {
        $analysis = $this->analysis([
            $this->measured(3.6, CheckSeverity::INFO),
            new TextLine('A', new Box(0, 0, 100, 20), null, false, null, UnmeasurableReason::TRANSPARENT, CheckSeverity::INFO),
            new TextLine('B', new Box(0, 30, 100, 50), null, false, null, UnmeasurableReason::TRANSPARENT, CheckSeverity::INFO),
        ]);

        $this->assertSame(3.6, $analysis->weakestRatio());
        $this->assertSame(1, $analysis->countAtOverallLevel());
    }

    #[Test]
    public function countAtOverallLevelCountsUnmeasurableLinesWhenNoRatioIsQuoted(): void
    {
        $analysis = $this->analysis([
            new TextLine('A', new Box(0, 0, 100, 20), null, false, null, UnmeasurableReason::NO_COLOR, CheckSeverity::INFO),
            new TextLine('B', new Box(0, 30, 100, 50), null, false, null, UnmeasurableReason::NO_GLYPHS, CheckSeverity::INFO),
            $this->measured(8.0, CheckSeverity::OK),
        ]);

        $this->assertNull($analysis->weakestRatio());
        $this->assertSame(2, $analysis->countAtOverallLevel());
    }

    /**
     * @param list<TextLine> $lines
     */
    private function analysis(array $lines, CheckSeverity $severity = CheckSeverity::INFO): TextContrastAnalysis
    {
        return new TextContrastAnalysis(7, 'abc', 1700000000, $severity, 'anthropic', 'claude-x', 1700000100, 800, 600, $lines);
    }

    private function measured(float $worst, CheckSeverity $severity): TextLine
    {
        return new TextLine('Line', new Box(0, 0, 100, 20), new Rgb(0, 0, 0), false, new LineMeasurement($worst, $worst, 0.0, 0), null, $severity);
    }

    private function file(string $sha1, int $modificationTime): FileInterface
    {
        $file = $this->createStub(FileInterface::class);
        $file->method('getSha1')->willReturn($sha1);
        $file->method('getModificationTime')->willReturn($modificationTime);

        return $file;
    }
}
