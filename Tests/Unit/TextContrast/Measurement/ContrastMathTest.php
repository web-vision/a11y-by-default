<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\TextContrast\Measurement;

use FGTCLB\A11yByDefault\TextContrast\Measurement\ContrastMath;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Rgb;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ContrastMathTest extends UnitTestCase
{
    /**
     * @return array<string, array{string, string, float, float}>
     */
    public static function ratios(): array
    {
        return [
            'black on white' => ['#FFFFFF', '#000000', 21.0, 1e-9],
            'threshold grey' => ['#767676', '#FFFFFF', 4.54, 0.005],
            'just below' => ['#777777', '#FFFFFF', 4.48, 0.005],
            'blue' => ['#FFFFFF', '#4C76BF', 4.52, 0.005],
            'teal' => ['#FFFFFF', '#208AB5', 3.91, 0.005],
        ];
    }

    #[Test]
    #[DataProvider('ratios')]
    public function ratioMatchesReference(string $a, string $b, float $expected, float $delta): void
    {
        $first = Rgb::fromHex($a);
        $second = Rgb::fromHex($b);
        $this->assertNotNull($first);
        $this->assertNotNull($second);

        $this->assertEqualsWithDelta($expected, ContrastMath::ratio($first, $second), $delta);
    }

    #[Test]
    public function ratioIsSymmetric(): void
    {
        $a = new Rgb(12, 200, 90);
        $b = new Rgb(250, 30, 140);

        $this->assertSame(ContrastMath::ratio($a, $b), ContrastMath::ratio($b, $a));
    }

    #[Test]
    public function hexRoundTrip(): void
    {
        $this->assertSame('#4C76BF', Rgb::fromHex('4c76bf')?->toHex());
        $this->assertSame('#0A0B0C', Rgb::fromInt(0x0A0B0C)->toHex());
        $this->assertNull(Rgb::fromHex('#12345'));
        $this->assertNull(Rgb::fromHex('#GG0000'));
    }
}
