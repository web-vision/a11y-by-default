<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\ImageCheck\Rule;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Configuration\PhpExtensionAvailability;
use FGTCLB\A11yByDefault\FileName\FileNameConventionAnalyzer;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\Rule\FileNameConventionCheck;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileSubject;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Resource\File;

final class FileNameConventionCheckTest extends TestCase
{
    private function check(string $switch = '1'): FileNameConventionCheck
    {
        $configuration = $this->createMock(ExtensionConfiguration::class);
        $configuration->method('get')->willReturn(['features' => ['fileNameCheck' => $switch]]);

        return new FileNameConventionCheck(
            new FileNameConventionAnalyzer(),
            new FeatureToggles($configuration, $this->createMock(PhpExtensionAvailability::class)),
        );
    }

    private function subject(string $name, string $mimeType = 'image/jpeg'): FileSubject
    {
        $file = $this->createMock(File::class);
        $file->method('getUid')->willReturn(42);
        $file->method('getMimeType')->willReturn($mimeType);
        $file->method('getName')->willReturn($name);

        return new FileSubject($file);
    }

    #[Test]
    public function identifierAndScope(): void
    {
        $check = $this->check();

        $this->assertSame('file-name-convention', $check->getIdentifier());
        $this->assertSame(CheckScope::FILE, $check->getScope());
    }

    #[Test]
    public function isEnabledFollowsTheSwitch(): void
    {
        $this->assertTrue($this->check('1')->isEnabled());
        $this->assertFalse($this->check('0')->isEnabled());
    }

    #[Test]
    public function warnsAboutACameraFileName(): void
    {
        $result = $this->check()->check($this->subject('IMG_4711.jpg'));

        $this->assertSame(CheckSeverity::WARNING, $result->severity);
        $this->assertSame(['pattern' => 'camera'], $result->details);
        $this->assertSame(42, $result->fileUid);
        $this->assertNull($result->fileReferenceUid);
    }

    #[Test]
    public function reportsTheCounterOfAGenericName(): void
    {
        $result = $this->check()->check($this->subject('bild-3.jpg'));

        $this->assertSame(['pattern' => 'generic', 'counter' => 3], $result->details);
    }

    #[Test]
    public function reportsADateAsItsOwnPattern(): void
    {
        $result = $this->check()->check($this->subject('2024-05-12.jpg'));

        $this->assertSame(['pattern' => 'date'], $result->details);
    }

    #[Test]
    public function aDescriptiveNameIsOk(): void
    {
        $result = $this->check()->check($this->subject('team-photo-2024.jpg'));

        $this->assertSame(CheckSeverity::OK, $result->severity);
    }

    #[Test]
    public function nonImagesAreOk(): void
    {
        $result = $this->check()->check($this->subject('IMG_4711.pdf', 'application/pdf'));

        $this->assertSame(CheckSeverity::OK, $result->severity);
    }
}
