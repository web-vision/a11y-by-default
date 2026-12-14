<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\ImageCheck\Rule;

use FGTCLB\A11yByDefault\FileName\FileNameConventionAnalyzer;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\Rule\SuspiciousAltTextCheck;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileReferenceSubject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;

final class SuspiciousAltTextCheckTest extends TestCase
{
    private function check(int $minLength = 5): SuspiciousAltTextCheck
    {
        return new SuspiciousAltTextCheck(
            new FileNameConventionAnalyzer(),
            [
                'default' => ['bild', 'foto'],
                'de' => ['bild', 'foto'],
                'en' => ['image', 'photo'],
            ],
            [
                'default' => ['bild von', 'grafik:'],
                'de' => ['bild von', 'abbildung', 'grafik:'],
                'en' => ['image of', 'photo of'],
            ],
            $minLength,
        );
    }

    private function subject(string $altText, ?string $language = null, string $fileName = 'team-meeting.jpg', int $decorative = 0): FileReferenceSubject
    {
        $file = $this->createMock(File::class);
        $file->method('getUid')->willReturn(42);
        $file->method('getMimeType')->willReturn('image/jpeg');
        $file->method('getName')->willReturn($fileName);

        $properties = ['alternative' => $altText, 'tx_a11ybydefault_decorative' => $decorative];
        $fileReference = $this->createMock(FileReference::class);
        $fileReference->method('getUid')->willReturn(7);
        $fileReference->method('getOriginalFile')->willReturn($file);
        $fileReference->method('hasProperty')->willReturnCallback(
            static fn(string $key): bool => array_key_exists($key, $properties)
        );
        $fileReference->method('getProperty')->willReturnCallback(
            static fn(string $key): mixed => $properties[$key]
        );

        return new FileReferenceSubject($fileReference, $language);
    }

    #[Test]
    public function identifier(): void
    {
        $this->assertSame('suspicious-alt-text', $this->check()->getIdentifier());
    }

    #[Test]
    public function descriptiveAltTextIsOk(): void
    {
        $result = $this->check()->check($this->subject('Two colleagues discussing a chart', 'en'));

        $this->assertSame(CheckSeverity::OK, $result->severity);
    }

    #[Test]
    public function emptyAltTextIsLeftToTheMissingAltTextCheck(): void
    {
        $this->assertSame(CheckSeverity::OK, $this->check()->check($this->subject(''))->severity);
    }

    #[Test]
    public function decorativeIsOk(): void
    {
        $this->assertSame(CheckSeverity::OK, $this->check()->check($this->subject('IMG_1234', decorative: 1))->severity);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function fileNameLikeProvider(): array
    {
        return [
            'image extension' => ['team-meeting.jpg in Berlin', 'other.jpg'],
            'equals file base name' => ['Team-Meeting', 'team-meeting.jpg'],
            'camera pattern' => ['IMG_1234', 'other.jpg'],
            'numeric only' => ['20240312', 'other.jpg'],
        ];
    }

    #[DataProvider('fileNameLikeProvider')]
    #[Test]
    public function detectsFileNameLikeAltTexts(string $altText, string $fileName): void
    {
        $result = $this->check(1)->check($this->subject($altText, 'en', $fileName));

        $this->assertSame(CheckSeverity::WARNING, $result->severity);
        $this->assertContains(SuspiciousAltTextCheck::PATTERN_FILENAME, $result->details['patterns'] ?? null);
    }

    #[Test]
    public function detectsGenericWordForTheSubjectLanguageIgnoringCaseAndPunctuation(): void
    {
        $result = $this->check(1)->check($this->subject(' Image. ', 'en'));

        $this->assertSame([SuspiciousAltTextCheck::PATTERN_GENERIC], $result->details['patterns'] ?? null);
    }

    #[Test]
    public function genericWordOfAnotherLanguageIsNotFlagged(): void
    {
        $result = $this->check(1)->check($this->subject('Image', 'de'));

        $this->assertNotContains(SuspiciousAltTextCheck::PATTERN_GENERIC, $result->details['patterns'] ?? []);
    }

    #[Test]
    public function unknownLanguageFallsBackToDefault(): void
    {
        $result = $this->check(1)->check($this->subject('Foto', 'ja'));

        $this->assertContains(SuspiciousAltTextCheck::PATTERN_GENERIC, $result->details['patterns'] ?? null);
    }

    #[Test]
    public function nullLanguageFallsBackToDefault(): void
    {
        $result = $this->check(1)->check($this->subject('Bild', null));

        $this->assertContains(SuspiciousAltTextCheck::PATTERN_GENERIC, $result->details['patterns'] ?? null);
    }

    #[Test]
    public function detectsRedundantPrefixAndReportsIt(): void
    {
        $result = $this->check()->check($this->subject('Image of two colleagues at a desk', 'en'));

        $this->assertSame([SuspiciousAltTextCheck::PATTERN_REDUNDANT_PREFIX], $result->details['patterns'] ?? null);
        $this->assertSame('image of', $result->details['prefix'] ?? null);
    }

    #[Test]
    public function detectsRedundantPrefixOfAnotherLanguageList(): void
    {
        $result = $this->check()->check($this->subject('Photo of two colleagues at a desk', 'de'));

        $this->assertSame([SuspiciousAltTextCheck::PATTERN_REDUNDANT_PREFIX], $result->details['patterns'] ?? null);
        $this->assertSame('photo of', $result->details['prefix'] ?? null);
    }

    #[Test]
    public function detectsRedundantPrefixOfALanguageListOnARecordWithoutLanguage(): void
    {
        $result = $this->check()->check($this->subject('Abbildung der Wahlbeteiligung', null));

        $this->assertSame([SuspiciousAltTextCheck::PATTERN_REDUNDANT_PREFIX], $result->details['patterns'] ?? null);
    }

    #[Test]
    public function reportsTheLongestMatchingPrefix(): void
    {
        $check = new SuspiciousAltTextCheck(
            new FileNameConventionAnalyzer(),
            [],
            [
                'de' => ['abbildung'],
                'en' => ['abbildung von'],
            ],
            1,
        );

        $result = $check->check($this->subject('Abbildung von Pilgern', 'de'));

        $this->assertSame('abbildung von', $result->details['prefix'] ?? null);
    }

    #[Test]
    public function tooShortCountsCollapsedWhitespace(): void
    {
        $result = $this->check(5)->check($this->subject('ab   c', 'en'));

        $this->assertContains(SuspiciousAltTextCheck::PATTERN_TOO_SHORT, $result->details['patterns'] ?? null);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function prefixInsideALongerWordProvider(): array
    {
        return [
            'german compound' => ['Abbildungsverzeichnis der Studie', 'de'],
            'english word starting with the prefix' => ['Image office building at night', 'en'],
        ];
    }

    #[DataProvider('prefixInsideALongerWordProvider')]
    #[Test]
    public function prefixOnlyMatchesOnAWordBoundary(string $altText, string $language): void
    {
        $result = $this->check(1)->check($this->subject($altText, $language));

        $this->assertNotContains(SuspiciousAltTextCheck::PATTERN_REDUNDANT_PREFIX, $result->details['patterns'] ?? []);
    }

    #[Test]
    public function prefixFollowedByPunctuationMatches(): void
    {
        $result = $this->check(1)->check($this->subject('Abbildung: Diagramm der Wahlbeteiligung', 'de'));

        $this->assertContains(SuspiciousAltTextCheck::PATTERN_REDUNDANT_PREFIX, $result->details['patterns'] ?? null);
        $this->assertSame('abbildung', $result->details['prefix'] ?? null);
    }

    #[Test]
    public function prefixEndingInPunctuationNeedsNoBoundary(): void
    {
        $result = $this->check(1)->check($this->subject('Grafik:Wahlbeteiligung 2024', 'de'));

        $this->assertContains(SuspiciousAltTextCheck::PATTERN_REDUNDANT_PREFIX, $result->details['patterns'] ?? null);
        $this->assertSame('grafik:', $result->details['prefix'] ?? null);
    }

    #[Test]
    public function detectsTooShortAltText(): void
    {
        $result = $this->check(5)->check($this->subject('Team', 'en'));

        $this->assertSame([SuspiciousAltTextCheck::PATTERN_TOO_SHORT], $result->details['patterns'] ?? null);
    }

    #[Test]
    public function reportsAllMatchingPatternsAtOnce(): void
    {
        $result = $this->check(5)->check($this->subject('Bild', 'de'));

        $this->assertContains(SuspiciousAltTextCheck::PATTERN_GENERIC, $result->details['patterns'] ?? null);
        $this->assertContains(SuspiciousAltTextCheck::PATTERN_TOO_SHORT, $result->details['patterns'] ?? null);
    }

    #[Test]
    public function multiWordAltTextIsNotRunThroughTheFileNameAnalyzer(): void
    {
        $result = $this->check(1)->check($this->subject('Dr. Müller at the 2024 summit', 'en'));

        $this->assertSame(CheckSeverity::OK, $result->severity);

        $result = $this->check(1)->check($this->subject('IMG_1234 at the summit', 'en'));

        $this->assertNotContains(SuspiciousAltTextCheck::PATTERN_FILENAME, $result->details['patterns'] ?? []);
    }

    #[Test]
    public function analyzerGenericPatternIsNotCountedAsFileNameLike(): void
    {
        $result = $this->check(1)->check($this->subject('Image', 'de'));

        $this->assertNotContains(SuspiciousAltTextCheck::PATTERN_FILENAME, $result->details['patterns'] ?? []);
    }
}
