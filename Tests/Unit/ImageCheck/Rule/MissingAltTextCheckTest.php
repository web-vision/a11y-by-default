<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\ImageCheck\Rule;

use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\Rule\MissingAltTextCheck;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileReferenceSubject;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileSubject;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;

final class MissingAltTextCheckTest extends TestCase
{
    /**
     * @param array<string, mixed> $properties effective (merged) properties
     */
    private function subject(array $properties, string $mimeType = 'image/jpeg'): FileReferenceSubject
    {
        $file = $this->createMock(File::class);
        $file->method('getUid')->willReturn(42);
        $file->method('getMimeType')->willReturn($mimeType);
        $file->method('getName')->willReturn('team.jpg');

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
    public function identifierAndScope(): void
    {
        $check = new MissingAltTextCheck();

        $this->assertSame('missing-alt-text', $check->getIdentifier());
        $this->assertSame(CheckScope::REFERENCE, $check->getScope());
    }

    #[Test]
    public function reportsErrorForEmptyAltTextOnInformativeImage(): void
    {
        $result = (new MissingAltTextCheck())->check(
            $this->subject(['alternative' => '   ', 'tx_a11ybydefault_decorative' => 0])
        );

        $this->assertSame(CheckSeverity::ERROR, $result->severity);
        $this->assertSame('missing-alt-text', $result->checkIdentifier);
        $this->assertSame(42, $result->fileUid);
        $this->assertSame(7, $result->fileReferenceUid);
        $this->assertSame(CheckScope::REFERENCE, $result->scope);
    }

    #[Test]
    public function decorativeImageWithoutAltTextIsOk(): void
    {
        $result = (new MissingAltTextCheck())->check(
            $this->subject(['alternative' => '', 'tx_a11ybydefault_decorative' => 1])
        );

        $this->assertSame(CheckSeverity::OK, $result->severity);
    }

    #[Test]
    public function imageWithAltTextIsOk(): void
    {
        $result = (new MissingAltTextCheck())->check(
            $this->subject(['alternative' => 'Team at the conference', 'tx_a11ybydefault_decorative' => 0])
        );

        $this->assertSame(CheckSeverity::OK, $result->severity);
    }

    #[Test]
    public function nonImageReferenceIsOk(): void
    {
        $result = (new MissingAltTextCheck())->check(
            $this->subject(['alternative' => '', 'tx_a11ybydefault_decorative' => 0], 'application/pdf')
        );

        $this->assertSame(CheckSeverity::OK, $result->severity);
    }

    #[Test]
    public function rejectsFileSubjects(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new MissingAltTextCheck())->check(new FileSubject($this->createMock(File::class)));
    }
}
