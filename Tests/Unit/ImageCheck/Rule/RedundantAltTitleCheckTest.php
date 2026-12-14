<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\ImageCheck\Rule;

use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\Rule\RedundantAltTitleCheck;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileReferenceSubject;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;

final class RedundantAltTitleCheckTest extends TestCase
{
    /**
     * @param array<string, mixed> $properties
     */
    private function subject(array $properties): FileReferenceSubject
    {
        $file = $this->createMock(File::class);
        $file->method('getUid')->willReturn(42);
        $file->method('getMimeType')->willReturn('image/png');

        $fileReference = $this->createMock(FileReference::class);
        $fileReference->method('getUid')->willReturn(7);
        $fileReference->method('getOriginalFile')->willReturn($file);
        $fileReference->method('hasProperty')->willReturnCallback(
            static fn(string $key): bool => array_key_exists($key, $properties)
        );
        $fileReference->method('getProperty')->willReturnCallback(
            static fn(string $key): mixed => $properties[$key]
        );

        return new FileReferenceSubject($fileReference);
    }

    #[Test]
    public function identifier(): void
    {
        $this->assertSame('redundant-alt-title', (new RedundantAltTitleCheck())->getIdentifier());
    }

    #[Test]
    public function warnsWhenAltAndTitleMatchIgnoringCaseAndWhitespace(): void
    {
        $result = (new RedundantAltTitleCheck())->check($this->subject([
            'alternative' => 'Team at the conference',
            'title' => '  team AT the conference ',
            'tx_a11ybydefault_decorative' => 0,
        ]));

        $this->assertSame(CheckSeverity::WARNING, $result->severity);
    }

    #[Test]
    public function warnsWhenAltAndTitleOnlyDifferInInnerWhitespace(): void
    {
        $result = (new RedundantAltTitleCheck())->check($this->subject([
            'alternative' => 'Team at the conference',
            'title' => "Team  at\tthe conference",
            'tx_a11ybydefault_decorative' => 0,
        ]));

        $this->assertSame(CheckSeverity::WARNING, $result->severity);
    }

    #[Test]
    public function okWhenTitleIsEmpty(): void
    {
        $result = (new RedundantAltTitleCheck())->check($this->subject([
            'alternative' => 'Team',
            'title' => '',
            'tx_a11ybydefault_decorative' => 0,
        ]));

        $this->assertSame(CheckSeverity::OK, $result->severity);
    }

    #[Test]
    public function okWhenBothAreEmpty(): void
    {
        $result = (new RedundantAltTitleCheck())->check($this->subject([
            'alternative' => '',
            'title' => '',
            'tx_a11ybydefault_decorative' => 0,
        ]));

        $this->assertSame(CheckSeverity::OK, $result->severity);
    }

    #[Test]
    public function okWhenTheyDiffer(): void
    {
        $result = (new RedundantAltTitleCheck())->check($this->subject([
            'alternative' => 'Team at the conference',
            'title' => 'Annual conference 2026',
            'tx_a11ybydefault_decorative' => 0,
        ]));

        $this->assertSame(CheckSeverity::OK, $result->severity);
    }

    #[Test]
    public function decorativeIsOkEvenWhenIdentical(): void
    {
        $result = (new RedundantAltTitleCheck())->check($this->subject([
            'alternative' => 'Ornament',
            'title' => 'Ornament',
            'tx_a11ybydefault_decorative' => 1,
        ]));

        $this->assertSame(CheckSeverity::OK, $result->severity);
    }
}
