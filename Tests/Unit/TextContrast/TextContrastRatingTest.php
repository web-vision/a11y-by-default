<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\TextContrast;

use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Box;
use FGTCLB\A11yByDefault\TextContrast\Measurement\LineMeasurement;
use FGTCLB\A11yByDefault\TextContrast\TextContrastRating;
use FGTCLB\A11yByDefault\TextContrast\TextLine;
use FGTCLB\A11yByDefault\TextContrast\UnmeasurableReason;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TextContrastRatingTest extends UnitTestCase
{
    /**
     * @return iterable<string, array{?float, bool, CheckSeverity}>
     */
    public static function lineProvider(): iterable
    {
        yield 'below 3 warns' => [2.99, false, CheckSeverity::WARNING];
        yield '3 is a note' => [3.0, false, CheckSeverity::INFO];
        yield 'just below 4.5 is a note' => [4.49, false, CheckSeverity::INFO];
        yield '4.5 passes' => [4.5, false, CheckSeverity::OK];
        yield '21 passes' => [21.0, false, CheckSeverity::OK];
        yield 'unmeasurable is a note' => [null, false, CheckSeverity::INFO];
        yield 'logo is exempt' => [1.1, true, CheckSeverity::OK];
        yield 'unmeasurable logo is exempt' => [null, true, CheckSeverity::OK];
    }

    #[Test]
    #[DataProvider('lineProvider')]
    public function ratesLine(?float $worst, bool $isLogo, CheckSeverity $expected): void
    {
        $measurement = $worst === null ? null : new LineMeasurement($worst, $worst, 0.0, 1);

        $this->assertSame($expected, (new TextContrastRating())->forLine($measurement, $isLogo));
    }

    #[Test]
    public function overallIsTheWorstLine(): void
    {
        $lines = [$this->line(CheckSeverity::OK), $this->line(CheckSeverity::INFO), $this->line(CheckSeverity::WARNING)];

        $this->assertSame(CheckSeverity::WARNING, (new TextContrastRating())->overall($lines));
    }

    #[Test]
    public function overallOfNoLinesIsOk(): void
    {
        $this->assertSame(CheckSeverity::OK, (new TextContrastRating())->overall([]));
    }

    private function line(CheckSeverity $severity): TextLine
    {
        return new TextLine('x', new Box(0, 0, 10, 10), null, false, null, UnmeasurableReason::NO_COLOR, $severity);
    }
}
