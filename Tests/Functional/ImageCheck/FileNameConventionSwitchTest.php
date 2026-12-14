<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\ImageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileSubject;
use FGTCLB\A11yByDefault\ImageCheck\SubjectChecker;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FileNameConventionSwitchTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    /**
     * @return list<string> identifiers of the findings
     */
    private function findingsFor(string $fileName, string $switch): array
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['a11y_by_default']['features']['fileNameCheck'] = $switch;
        $file = $this->createMock(File::class);
        $file->method('getUid')->willReturn(1);
        $file->method('getMimeType')->willReturn('image/jpeg');
        $file->method('getName')->willReturn($fileName);

        $incomplete = false;
        $findings = $this->get(SubjectChecker::class)->run(CheckScope::FILE, new FileSubject($file), $incomplete);
        $this->assertFalse($incomplete);

        return array_map(static fn($result): string => $result->checkIdentifier, $findings);
    }

    #[Test]
    public function theSwitchOffReportsNoFileNameFinding(): void
    {
        $this->assertSame([], $this->findingsFor('IMG_4711.jpg', '0'));
    }

    #[Test]
    public function theSwitchOnReportsTheFileNameFinding(): void
    {
        $this->assertSame(['file-name-convention'], $this->findingsFor('IMG_4711.jpg', '1'));
        $this->assertSame(['file-name-convention'], $this->findingsFor('2024-05-12.jpg', '1'));
        $this->assertSame([], $this->findingsFor('team-photo.jpg', '1'));
    }
}
