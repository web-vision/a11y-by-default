<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\Imaging;

use FGTCLB\A11yByDefault\Imaging\FalImagePreprocessor;
use FGTCLB\A11yByDefault\Imaging\ImagePreprocessorInterface;
use FGTCLB\A11yByDefault\Imaging\PreprocessedImage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FalImagePreprocessorTest extends UnitTestCase
{
    private const FALLBACK_RESULT_DATA = 'gd-fallback-bytes';

    private function processedFile(int $width, int $height, string $mimeType, string $contents): ProcessedFile
    {
        $processed = $this->createMock(ProcessedFile::class);
        $processed->method('getProperty')->willReturnMap([
            ['width', $width],
            ['height', $height],
        ]);
        $processed->method('getMimeType')->willReturn($mimeType);
        $processed->method('getContents')->willReturn($contents);

        return $processed;
    }

    /**
     * @param array<string, mixed>|null $expectedInstructions
     */
    private function sourceFile(
        string $mimeType = 'image/jpeg',
        ?ProcessedFile $processed = null,
        ?\Throwable $failure = null,
        ?array $expectedInstructions = null,
    ): File&MockObject {
        $file = $this->createMock(File::class);
        $file->method('getMimeType')->willReturn($mimeType);
        $invocation = $file->expects($this->once())->method('process');
        if ($expectedInstructions !== null) {
            $invocation->with(ProcessedFile::CONTEXT_IMAGECROPSCALEMASK, $expectedInstructions);
        }
        if ($failure !== null) {
            $invocation->willThrowException($failure);
        } else {
            $invocation->willReturn($processed);
        }

        return $file;
    }

    private function fallback(bool $expectUse): ImagePreprocessorInterface&MockObject
    {
        $fallback = $this->createMock(ImagePreprocessorInterface::class);
        $fallback->expects($expectUse ? $this->once() : $this->never())
            ->method('prepare')
            ->willReturn(new PreprocessedImage(self::FALLBACK_RESULT_DATA, 'image/jpeg'));

        return $fallback;
    }

    #[Test]
    public function returnsTheProcessedFilesContentsAndMimeType(): void
    {
        $file = $this->sourceFile(processed: $this->processedFile(1024, 512, 'image/jpeg', 'scaled-bytes'));

        $result = (new FalImagePreprocessor($this->fallback(false)))->prepare($file, 1024);

        $this->assertSame('scaled-bytes', $result->data);
        $this->assertSame('image/jpeg', $result->mimeType);
    }

    #[Test]
    public function asksForTheConfiguredMaximumDimensionWithoutForcingAnExtension(): void
    {
        $file = $this->sourceFile(
            'image/png',
            $this->processedFile(800, 600, 'image/png', 'scaled-bytes'),
            expectedInstructions: ['maxWidth' => 800, 'maxHeight' => 800],
        );

        (new FalImagePreprocessor($this->fallback(false)))->prepare($file, 800);
    }

    /**
     * A TIFF reaches no vision API, so FAL is asked to convert it.
     */
    #[Test]
    public function forcesJpegForAFormatTheVisionApisDoNotAccept(): void
    {
        $file = $this->sourceFile(
            'image/tiff',
            $this->processedFile(1024, 512, 'image/jpeg', 'converted-bytes'),
            expectedInstructions: ['maxWidth' => 1024, 'maxHeight' => 1024, 'fileExtension' => 'jpg'],
        );

        $result = (new FalImagePreprocessor($this->fallback(false)))->prepare($file, 1024);

        $this->assertSame('converted-bytes', $result->data);
    }

    #[Test]
    public function processesTheOriginalFileOfAReference(): void
    {
        $original = $this->sourceFile(processed: $this->processedFile(1024, 512, 'image/jpeg', 'scaled-bytes'));
        $reference = $this->createMock(FileReference::class);
        $reference->method('getOriginalFile')->willReturn($original);

        $result = (new FalImagePreprocessor($this->fallback(false)))->prepare($reference, 1024);

        $this->assertSame('scaled-bytes', $result->data);
    }

    #[Test]
    public function fallsBackForAFileThatTheProcessingCannotHandle(): void
    {
        $file = $this->createMock(FileInterface::class);

        $result = (new FalImagePreprocessor($this->fallback(true)))->prepare($file, 1024);

        $this->assertSame(self::FALLBACK_RESULT_DATA, $result->data);
    }

    /**
     * Without a graphics processor TYPO3 does not fail: the resize short-circuits and the processed file points at
     * the original. Uploading a full-size original to a vision API is what this class exists to avoid, so the
     * oversized result is the signal to fall back to GD.
     */
    #[Test]
    public function fallsBackWhenTheResultIsStillLargerThanTheMaximumDimension(): void
    {
        $file = $this->sourceFile(processed: $this->processedFile(6000, 4000, 'image/jpeg', 'original-bytes'));

        $subject = new FalImagePreprocessor($this->fallback(true));

        $this->assertSame(self::FALLBACK_RESULT_DATA, $subject->prepare($file, 1024)->data);
    }

    #[Test]
    public function fallsBackWhenTheResultIsStillInAFormatTheVisionApisDoNotAccept(): void
    {
        $file = $this->sourceFile('image/tiff', $this->processedFile(800, 600, 'image/tiff', 'original-bytes'));

        $this->assertSame(
            self::FALLBACK_RESULT_DATA,
            (new FalImagePreprocessor($this->fallback(true)))->prepare($file, 1024)->data,
        );
    }

    #[Test]
    public function fallsBackWhenImageProcessingFails(): void
    {
        $file = $this->sourceFile(failure: new \RuntimeException('convert not found', 1797253434));

        $this->assertSame(
            self::FALLBACK_RESULT_DATA,
            (new FalImagePreprocessor($this->fallback(true)))->prepare($file, 1024)->data,
        );
    }

    #[Test]
    public function fallsBackWhenTheProcessedFileReportsNoDimensions(): void
    {
        $file = $this->sourceFile(processed: $this->processedFile(0, 0, 'image/jpeg', 'unreadable-bytes'));

        $this->assertSame(
            self::FALLBACK_RESULT_DATA,
            (new FalImagePreprocessor($this->fallback(true)))->prepare($file, 1024)->data,
        );
    }

    #[Test]
    public function fallsBackWhenTheProcessedFileHasNoUsableContents(): void
    {
        $file = $this->sourceFile(processed: $this->processedFile(1024, 512, 'image/jpeg', ''));

        $this->assertSame(
            self::FALLBACK_RESULT_DATA,
            (new FalImagePreprocessor($this->fallback(true)))->prepare($file, 1024)->data,
        );
    }
}
