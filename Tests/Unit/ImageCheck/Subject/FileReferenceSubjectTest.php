<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\ImageCheck\Subject;

use FGTCLB\A11yByDefault\ImageCheck\Subject\FileReferenceSubject;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;

final class FileReferenceSubjectTest extends TestCase
{
    #[Test]
    public function wrapsOriginalFileUidAndOwnReferenceUid(): void
    {
        $file = $this->createMock(File::class);
        $file->method('getUid')->willReturn(42);

        $fileReference = $this->createMock(FileReference::class);
        $fileReference->method('getUid')->willReturn(7);
        $fileReference->method('getOriginalFile')->willReturn($file);

        $subject = new FileReferenceSubject($fileReference);

        $this->assertSame(42, $subject->getFileUid());
        $this->assertSame(7, $subject->getFileReferenceUid());
        $this->assertSame($file, $subject->getFile());
    }

    #[Test]
    public function languageIsoCodeDefaultsToNull(): void
    {
        $subject = new FileReferenceSubject($this->createMock(FileReference::class));

        $this->assertNull($subject->getLanguageIsoCode());
    }

    #[Test]
    public function exposesLanguageIsoCodeAndFileReference(): void
    {
        $fileReference = $this->createMock(FileReference::class);

        $subject = new FileReferenceSubject($fileReference, 'en');

        $this->assertSame('en', $subject->getLanguageIsoCode());
        $this->assertSame($fileReference, $subject->getFileReference());
    }

    #[Test]
    public function effectiveTextIsTrimmedAndEmptyForMissingOrNonScalarProperties(): void
    {
        $fileReference = $this->createMock(FileReference::class);
        $fileReference->method('hasProperty')->willReturnMap([
            ['alternative', true],
            ['title', true],
            ['description', false],
        ]);
        $fileReference->method('getProperty')->willReturnMap([
            ['alternative', '  Team at the conference  '],
            ['title', null],
        ]);

        $subject = new FileReferenceSubject($fileReference);

        $this->assertSame('Team at the conference', $subject->getEffectiveText('alternative'));
        $this->assertSame('', $subject->getEffectiveText('title'));
        $this->assertSame('', $subject->getEffectiveText('description'));
    }

    #[Test]
    public function isDecorativeReadsTheReferenceFlag(): void
    {
        $decorative = $this->createMock(FileReference::class);
        $decorative->method('hasProperty')->willReturn(true);
        $decorative->method('getProperty')->with('tx_a11ybydefault_decorative')->willReturn(1);

        $informative = $this->createMock(FileReference::class);
        $informative->method('hasProperty')->willReturn(true);
        $informative->method('getProperty')->with('tx_a11ybydefault_decorative')->willReturn(0);

        $withoutColumn = $this->createMock(FileReference::class);
        $withoutColumn->method('hasProperty')->willReturn(false);

        $this->assertTrue((new FileReferenceSubject($decorative))->isDecorative());
        $this->assertFalse((new FileReferenceSubject($informative))->isDecorative());
        $this->assertFalse((new FileReferenceSubject($withoutColumn))->isDecorative());
    }
}
