<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\TextContrast\Measurement;

use FGTCLB\A11yByDefault\TextContrast\Measurement\Box;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class BoxTest extends UnitTestCase
{
    #[Test]
    public function fromArrayAcceptsFourIntegers(): void
    {
        $box = Box::fromArray([10, 20, 30, 40]);

        $this->assertEquals(new Box(10, 20, 30, 40), $box);
        $this->assertSame([10, 20, 30, 40], $box?->toArray());
    }

    #[Test]
    public function fromArrayRejectsAnythingElse(): void
    {
        $this->assertNull(Box::fromArray([1, 2, 3]));
        $this->assertNull(Box::fromArray(['a', 2, 3, 4]));
        $this->assertNull(Box::fromArray('x'));
    }

    #[Test]
    public function clampSortsSwappedCorners(): void
    {
        $this->assertEquals(new Box(10, 20, 50, 60), (new Box(50, 60, 10, 20))->clampTo(100, 100));
    }

    #[Test]
    public function clampLimitsToImage(): void
    {
        $this->assertEquals(new Box(0, 0, 100, 80), (new Box(-5, -5, 500, 500))->clampTo(100, 80));
    }

    #[Test]
    public function clampRejectsDegenerateBoxes(): void
    {
        $this->assertNull((new Box(10, 10, 11, 50))->clampTo(100, 100));
        $this->assertNull((new Box(200, 200, 300, 300))->clampTo(100, 100));
    }

    #[Test]
    public function scaledToUsesIntegerArithmeticAndPadding(): void
    {
        $this->assertEquals(
            new Box(95, 298, 1430, 338),
            (new Box(45, 137, 649, 152))->scaledTo(1456, 819, 3200, 1800, 3),
        );
    }

    #[Test]
    public function scaledToWithSameSizeKeepsTheBox(): void
    {
        $box = new Box(45, 137, 649, 152);

        $this->assertEquals($box, $box->scaledTo(1456, 819, 1456, 819, 0));
    }

    #[Test]
    public function scaledToClampsPaddedBox(): void
    {
        $this->assertEquals(
            new Box(0, 0, 3200, 1800),
            (new Box(0, 0, 1456, 819))->scaledTo(1456, 819, 3200, 1800, 3),
        );
    }
}
