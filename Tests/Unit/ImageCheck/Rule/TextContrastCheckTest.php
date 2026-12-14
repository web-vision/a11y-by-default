<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\ImageCheck\Rule;

use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\Rule\TextContrastCheck;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileSubject;
use FGTCLB\A11yByDefault\Tests\Unit\TextContrast\CreatesTextContrastAccess;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Box;
use FGTCLB\A11yByDefault\TextContrast\Measurement\LineMeasurement;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Rgb;
use FGTCLB\A11yByDefault\TextContrast\TextContrastAnalysis;
use FGTCLB\A11yByDefault\TextContrast\TextContrastRepository;
use FGTCLB\A11yByDefault\TextContrast\TextLine;
use FGTCLB\A11yByDefault\TextContrast\UnmeasurableReason;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TextContrastCheckTest extends UnitTestCase
{
    use CreatesTextContrastAccess;

    private function check(?TextContrastAnalysis $analysis, bool $enabled = true): TextContrastCheck
    {
        $repository = $this->createMock(TextContrastRepository::class);
        $repository->method('findByFileUid')->willReturn($analysis);

        return new TextContrastCheck($repository, $this->createTextContrastAccess($enabled));
    }

    private function file(string $mimeType = 'image/png', string $sha1 = 'abc', int $modificationTime = 1700000000): File
    {
        $file = $this->createMock(File::class);
        $file->method('getUid')->willReturn(7);
        $file->method('getMimeType')->willReturn($mimeType);
        $file->method('getSha1')->willReturn($sha1);
        $file->method('getModificationTime')->willReturn($modificationTime);

        return $file;
    }

    /**
     * @param list<TextLine> $lines
     */
    private function analysis(array $lines, CheckSeverity $severity, string $sha1 = 'abc'): TextContrastAnalysis
    {
        return new TextContrastAnalysis(7, $sha1, 1700000000, $severity, 'anthropic', 'claude-x', 1700000100, 800, 600, $lines);
    }

    private function line(float $worst, CheckSeverity $severity): TextLine
    {
        return new TextLine('Line', new Box(0, 0, 100, 20), new Rgb(0, 0, 0), false, new LineMeasurement($worst, $worst, 0.0, 0), null, $severity);
    }

    #[Test]
    public function identifierAndScope(): void
    {
        $check = $this->check(null);

        $this->assertSame('text-contrast', $check->getIdentifier());
        $this->assertSame(CheckScope::FILE, $check->getScope());
    }

    #[Test]
    public function disabledFeatureIsOk(): void
    {
        $analysis = $this->analysis([$this->line(1.2, CheckSeverity::WARNING)], CheckSeverity::WARNING);

        $this->assertSame(CheckSeverity::OK, $this->check($analysis, false)->check(new FileSubject($this->file()))->severity);
    }

    #[Test]
    public function noAnalysisIsOk(): void
    {
        $this->assertSame(CheckSeverity::OK, $this->check(null)->check(new FileSubject($this->file()))->severity);
    }

    #[Test]
    public function staleAnalysisIsOk(): void
    {
        $analysis = $this->analysis([$this->line(1.2, CheckSeverity::WARNING)], CheckSeverity::WARNING, 'old');

        $this->assertSame(CheckSeverity::OK, $this->check($analysis)->check(new FileSubject($this->file(sha1: 'new')))->severity);
    }

    #[Test]
    public function staleAnalysisWithoutSha1IsOk(): void
    {
        $analysis = $this->analysis([$this->line(1.2, CheckSeverity::WARNING)], CheckSeverity::WARNING, '');

        $this->assertSame(CheckSeverity::OK, $this->check($analysis)->check(new FileSubject($this->file(sha1: '', modificationTime: 1800000000)))->severity);
    }

    #[Test]
    public function okAnalysisIsOk(): void
    {
        $analysis = $this->analysis([$this->line(7.0, CheckSeverity::OK)], CheckSeverity::OK);

        $this->assertSame(CheckSeverity::OK, $this->check($analysis)->check(new FileSubject($this->file()))->severity);
    }

    #[Test]
    public function warningAnalysisGivesWarningWithDetails(): void
    {
        $analysis = $this->analysis([
            $this->line(1.21414, CheckSeverity::WARNING),
            $this->line(2.5, CheckSeverity::WARNING),
            $this->line(4.0, CheckSeverity::INFO),
        ], CheckSeverity::WARNING);

        $result = $this->check($analysis)->check(new FileSubject($this->file()));

        $this->assertSame(CheckSeverity::WARNING, $result->severity);
        $this->assertSame('text-contrast', $result->checkIdentifier);
        $this->assertSame(7, $result->fileUid);
        $this->assertNull($result->fileReferenceUid);
        $this->assertSame(CheckScope::FILE, $result->scope);
        $this->assertSame('Text in the image has insufficient contrast.', $result->message);
        $this->assertSame(['count' => 2, 'worst' => 1.2141], $result->details);
    }

    #[Test]
    public function infoAnalysisGivesInfo(): void
    {
        $analysis = $this->analysis([$this->line(4.0, CheckSeverity::INFO), $this->line(7.0, CheckSeverity::OK)], CheckSeverity::INFO);

        $result = $this->check($analysis)->check(new FileSubject($this->file()));

        $this->assertSame(CheckSeverity::INFO, $result->severity);
        $this->assertSame('Text in the image may only be readable when displayed large.', $result->message);
        $this->assertSame(['count' => 1, 'worst' => 4.0], $result->details);
    }

    #[Test]
    public function infoCausedByAnUnmeasurableLineQuotesNoRatio(): void
    {
        $unmeasurable = new TextLine('Line', new Box(0, 0, 100, 20), null, false, null, UnmeasurableReason::NO_COLOR, CheckSeverity::INFO);
        $analysis = $this->analysis([$unmeasurable, $this->line(8.0, CheckSeverity::OK)], CheckSeverity::INFO);

        $result = $this->check($analysis)->check(new FileSubject($this->file()));

        $this->assertSame('Text in the image could not be measured.', $result->message);
        $this->assertSame(['count' => 1, 'worst' => null], $result->details);
    }

    #[Test]
    public function infoCountsOnlyTheMeasuredLinesItQuotesARatioFor(): void
    {
        $transparent = new TextLine('Line', new Box(0, 0, 100, 20), null, false, null, UnmeasurableReason::TRANSPARENT, CheckSeverity::INFO);
        $analysis = $this->analysis([$this->line(3.6, CheckSeverity::INFO), $transparent, $transparent], CheckSeverity::INFO);

        $result = $this->check($analysis)->check(new FileSubject($this->file()));

        $this->assertSame('Text in the image may only be readable when displayed large.', $result->message);
        $this->assertSame(['count' => 1, 'worst' => 3.6], $result->details);
    }

    #[Test]
    public function svgIsOk(): void
    {
        $analysis = $this->analysis([$this->line(1.2, CheckSeverity::WARNING)], CheckSeverity::WARNING);

        $this->assertSame(CheckSeverity::OK, $this->check($analysis)->check(new FileSubject($this->file('image/svg+xml')))->severity);
    }
}
