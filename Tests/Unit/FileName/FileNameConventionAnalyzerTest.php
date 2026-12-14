<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\FileName;

use FGTCLB\A11yByDefault\FileName\FileNameConventionAnalyzer;
use FGTCLB\A11yByDefault\FileName\FileNameConventionPattern;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FileNameConventionAnalyzerTest extends TestCase
{
    private FileNameConventionAnalyzer $analyzer;

    protected function setUp(): void
    {
        $this->analyzer = new FileNameConventionAnalyzer();
    }

    #[Test]
    public function detectsCameraPrefixedFileName(): void
    {
        $this->assertSame(
            FileNameConventionPattern::CAMERA,
            $this->analyzer->analyze('IMG_1234.jpg'),
        );
    }

    #[Test]
    public function detectsCameraTimestampFileName(): void
    {
        $this->assertSame(
            FileNameConventionPattern::CAMERA,
            $this->analyzer->analyze('20170615_163136.jpg'),
        );
    }

    #[Test]
    public function detectsNumericOnlyFileName(): void
    {
        $this->assertSame(
            FileNameConventionPattern::NUMERIC,
            $this->analyzer->analyze('123456.png'),
        );
    }

    #[Test]
    public function detectsRandomHashFileName(): void
    {
        $this->assertSame(
            FileNameConventionPattern::HASH,
            $this->analyzer->analyze('a3f9c81e0b7d.jpg'),
        );
    }

    #[Test]
    public function detectsGenericFileName(): void
    {
        $this->assertSame(
            FileNameConventionPattern::GENERIC,
            $this->analyzer->analyze('screenshot.png'),
        );
    }

    #[Test]
    public function returnsNullForDescriptiveFileName(): void
    {
        $this->assertNull($this->analyzer->analyze('team-photo-2026-conference.jpg'));
    }

    #[Test]
    public function returnsNullForAnotherDescriptiveFileName(): void
    {
        $this->assertNull($this->analyzer->analyze('product-blue-widget-front-view.png'));
    }
}
