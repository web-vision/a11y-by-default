<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\TextContrast;

use FGTCLB\A11yByDefault\TextContrast\VisionImageSize;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class VisionImageSizeTest extends UnitTestCase
{
    /**
     * @return array<string, array{0: int, 1: int, 2: int, 3: int}>
     */
    public static function sizes(): array
    {
        return [
            'landscape 16:9' => [1920, 1080, 1456, 819],
            'portrait' => [1075, 1520, 924, 1307],
            'wide banner' => [1730, 600, 1568, 544],
            'large photo' => [4000, 3000, 1270, 952],
            'small unchanged' => [761, 307, 761, 307],
            'medium unchanged' => [600, 400, 600, 400],
        ];
    }

    #[Test]
    #[DataProvider('sizes')]
    public function fitsToTheSizeClaudeProcesses(int $width, int $height, int $expectedWidth, int $expectedHeight): void
    {
        $this->assertSame([$expectedWidth, $expectedHeight], VisionImageSize::fit($width, $height));
    }
}
