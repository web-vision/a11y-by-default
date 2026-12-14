<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\ImageCheck\Subject;

use FGTCLB\A11yByDefault\ImageCheck\Subject\FileSubject;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Resource\File;

final class FileSubjectTest extends TestCase
{
    #[Test]
    public function wrapsFileUidAndHasNoFileReferenceUid(): void
    {
        $file = $this->createMock(File::class);
        $file->method('getUid')->willReturn(42);

        $subject = new FileSubject($file);

        $this->assertSame(42, $subject->getFileUid());
        $this->assertNull($subject->getFileReferenceUid());
        $this->assertSame($file, $subject->getFile());
    }
}
