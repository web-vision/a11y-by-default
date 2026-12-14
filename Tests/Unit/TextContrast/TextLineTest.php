<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\TextContrast;

use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Box;
use FGTCLB\A11yByDefault\TextContrast\Measurement\LineMeasurement;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Rgb;
use FGTCLB\A11yByDefault\TextContrast\TextLine;
use FGTCLB\A11yByDefault\TextContrast\UnmeasurableReason;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TextLineTest extends UnitTestCase
{
    #[Test]
    public function roundTripsThroughArray(): void
    {
        $line = new TextLine(
            'Hello',
            new Box(10, 20, 110, 60),
            new Rgb(255, 0, 16),
            false,
            new LineMeasurement(2.1235, 4.0, 0.5, 0),
            null,
            CheckSeverity::WARNING,
        );

        $array = $line->toArray();

        $this->assertSame(
            [
                'text' => 'Hello',
                'bbox' => [10, 20, 110, 60],
                'color' => '#FF0010',
                'isLogo' => false,
                'worst' => 2.1235,
                'best' => 4.0,
                'failShare' => 0.5,
                'reason' => null,
                'severity' => 'warning',
            ],
            $array,
        );
        $this->assertEquals($line, TextLine::fromArray($array));
    }

    #[Test]
    public function roundsFloatsToFourDecimals(): void
    {
        $line = new TextLine(
            'x',
            new Box(0, 0, 10, 10),
            new Rgb(0, 0, 0),
            false,
            new LineMeasurement(2.123456, 4.987654, 0.333333, 0),
            null,
            CheckSeverity::WARNING,
        );

        $array = $line->toArray();

        $this->assertSame(2.1235, $array['worst']);
        $this->assertSame(4.9877, $array['best']);
        $this->assertSame(0.3333, $array['failShare']);
    }

    #[Test]
    public function roundTripsUnmeasurableWithReason(): void
    {
        $line = new TextLine('Logo', new Box(0, 0, 50, 20), null, true, null, UnmeasurableReason::TRANSPARENT, CheckSeverity::OK);

        $array = $line->toArray();

        $this->assertSame('transparent', $array['reason']);
        $this->assertNull($array['worst']);
        $this->assertNull($array['color']);
        $this->assertEquals($line, TextLine::fromArray($array));
    }

    #[Test]
    public function fromArrayRejectsBrokenEntries(): void
    {
        $valid = (new TextLine('x', new Box(0, 0, 10, 10), null, false, null, UnmeasurableReason::NO_COLOR, CheckSeverity::INFO))->toArray();

        $withoutBbox = $valid;
        unset($withoutBbox['bbox']);
        $bogusReason = [...$valid, 'reason' => 'bogus'];
        $bogusSeverity = [...$valid, 'severity' => 'bogus'];
        $noTextAndNoReason = [...$valid, 'reason' => null];

        $this->assertNull(TextLine::fromArray($withoutBbox));
        $this->assertNull(TextLine::fromArray($bogusReason));
        $this->assertNull(TextLine::fromArray($bogusSeverity));
        $this->assertNull(TextLine::fromArray($noTextAndNoReason));
        $this->assertNull(TextLine::fromArray([]));
    }
}
