<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\TextContrast\View;

use FGTCLB\A11yByDefault\TextContrast\View\RatioFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class RatioFormatterTest extends UnitTestCase
{
    /**
     * @return array<string, array{float, string, string}>
     */
    public static function ratios(): array
    {
        return [
            'truncates 2.96 instead of rounding to 3.0' => [2.96, '.', '2.9'],
            'truncates 4.46 instead of rounding to 4.5' => [4.46, '.', '4.4'],
            'keeps an exact threshold' => [4.5, '.', '4.5'],
            'keeps a exact one decimal value' => [2.3, '.', '2.3'],
            'keeps three' => [3.0, '.', '3.0'],
            'uses the decimal separator' => [1.2141, ',', '1,2'],
            'handles 21' => [21.0, '.', '21.0'],
        ];
    }

    #[Test]
    #[DataProvider('ratios')]
    public function formatsTruncatedToOneDecimal(float $ratio, string $separator, string $expected): void
    {
        $this->assertSame($expected, RatioFormatter::format($ratio, $separator));
    }
}
