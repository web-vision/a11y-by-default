<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\TextContrast;

use FGTCLB\A11yByDefault\TextContrast\TextContrastAccess;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TextContrastAccessTest extends UnitTestCase
{
    use CreatesTextContrastAccess;

    private function access(bool $switchedOn = true, bool $gdLoaded = true): TextContrastAccess
    {
        return $this->createTextContrastAccess($switchedOn, $gdLoaded);
    }

    #[Test]
    public function isEnabledWhenSwitchedOn(): void
    {
        $this->assertTrue($this->access()->isEnabled());
    }

    #[Test]
    public function isDisabledWithoutTheSetting(): void
    {
        $this->assertFalse($this->access(false)->isEnabled());
    }

    #[Test]
    public function isDisabledWithoutGdEvenWhenSwitchedOn(): void
    {
        $this->assertFalse($this->access(true, false)->isEnabled());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function mimeTypes(): array
    {
        return [
            'png' => ['image/png', true],
            'svg' => ['image/svg+xml', false],
            'pdf' => ['application/pdf', false],
        ];
    }

    #[Test]
    #[DataProvider('mimeTypes')]
    public function isAnalyzableOnlyForRasterImages(string $mimeType, bool $expected): void
    {
        $file = $this->createStub(FileInterface::class);
        $file->method('getMimeType')->willReturn($mimeType);

        $this->assertSame($expected, $this->access()->isAnalyzable($file));
    }
}
