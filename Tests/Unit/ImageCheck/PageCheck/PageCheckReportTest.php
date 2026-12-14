<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\CollectedReference;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageCheckFinding;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageCheckReport;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Resource\FileReference;

final class PageCheckReportTest extends TestCase
{
    private function finding(
        int $referenceUid,
        int $fileUid,
        CheckScope $scope,
        CheckSeverity $severity,
        int $languageUid = 0,
        string $identifier = 'x',
    ): PageCheckFinding {
        return new PageCheckFinding(
            new CollectedReference($this->createMock(FileReference::class), 1, 'CE', 'Text & Media', $languageUid, false, 'tt_content', 1),
            new CheckResult($identifier, $fileUid, $scope === CheckScope::FILE ? null : $referenceUid, $scope, $severity, 'm'),
        );
    }

    #[Test]
    public function emptyReportIsOk(): void
    {
        $report = new PageCheckReport(1, [], true, false);

        $this->assertSame(CheckSeverity::OK, $report->getStatus());
        $this->assertSame(0, $report->getErrorCount());
        $this->assertSame(0, $report->getWarningCount());
    }

    #[Test]
    public function statusIsTheWorstSeverity(): void
    {
        $warningsOnly = new PageCheckReport(1, [$this->finding(1, 1, CheckScope::REFERENCE, CheckSeverity::WARNING)], true, false);
        $mixed = new PageCheckReport(1, [
            $this->finding(1, 1, CheckScope::REFERENCE, CheckSeverity::WARNING),
            $this->finding(2, 1, CheckScope::REFERENCE, CheckSeverity::ERROR),
        ], true, false);

        $this->assertSame(CheckSeverity::WARNING, $warningsOnly->getStatus());
        $this->assertSame(CheckSeverity::ERROR, $mixed->getStatus());
    }

    #[Test]
    public function onlyInfoFindingsGiveInfoStatus(): void
    {
        $report = new PageCheckReport(1, [$this->finding(1, 1, CheckScope::REFERENCE, CheckSeverity::INFO)], true, false);

        $this->assertSame(CheckSeverity::INFO, $report->getStatus());
        $this->assertSame(1, $report->getInfoCount());
        $this->assertSame(0, $report->getWarningCount());
        $this->assertSame(0, $report->getErrorCount());
    }

    #[Test]
    public function warningOutranksInfo(): void
    {
        $report = new PageCheckReport(1, [
            $this->finding(1, 1, CheckScope::REFERENCE, CheckSeverity::INFO),
            $this->finding(2, 1, CheckScope::REFERENCE, CheckSeverity::WARNING),
            $this->finding(3, 1, CheckScope::REFERENCE, CheckSeverity::INFO),
        ], true, false);

        $this->assertSame(CheckSeverity::WARNING, $report->getStatus());
    }

    #[Test]
    public function countsAFileScopeFindingOncePerFileAcrossReferences(): void
    {
        $report = new PageCheckReport(1, [
            // same file 9, used by references 1 and 2: one file-name warning
            new PageCheckFinding(
                new CollectedReference($this->createMock(FileReference::class), 10, 'A', 'Image', 0, false, 'tt_content', 10),
                new CheckResult('file-name-convention', 9, null, CheckScope::FILE, CheckSeverity::WARNING, 'm'),
            ),
            new PageCheckFinding(
                new CollectedReference($this->createMock(FileReference::class), 11, 'B', 'Image', 0, false, 'tt_content', 11),
                new CheckResult('file-name-convention', 9, null, CheckScope::FILE, CheckSeverity::WARNING, 'm'),
            ),
            $this->finding(1, 9, CheckScope::REFERENCE, CheckSeverity::ERROR, identifier: 'missing-alt-text'),
            $this->finding(2, 9, CheckScope::REFERENCE, CheckSeverity::ERROR, identifier: 'missing-alt-text'),
        ], true, false);

        $this->assertSame(1, $report->getWarningCount());
        $this->assertSame(2, $report->getErrorCount());
        $this->assertCount(4, $report->findings);
    }

    #[Test]
    public function groupsFindingsByLanguageWithAllLanguagesLast(): void
    {
        $report = new PageCheckReport(1, [
            $this->finding(1, 1, CheckScope::REFERENCE, CheckSeverity::ERROR, -1),
            $this->finding(2, 1, CheckScope::REFERENCE, CheckSeverity::ERROR, 2),
            $this->finding(3, 1, CheckScope::REFERENCE, CheckSeverity::ERROR, 0),
            $this->finding(4, 1, CheckScope::REFERENCE, CheckSeverity::ERROR, 0),
        ], true, false);

        $groups = $report->getFindingsByLanguage();

        $this->assertSame([0, 2, -1], array_keys($groups));
        $this->assertCount(2, $groups[0]);
    }

    #[Test]
    public function filteringByLanguageKeepsOnlyAccessibleFindings(): void
    {
        $report = new PageCheckReport(7, [
            $this->finding(1, 1, CheckScope::REFERENCE, CheckSeverity::ERROR, 0),
            $this->finding(2, 1, CheckScope::REFERENCE, CheckSeverity::ERROR, 1),
            $this->finding(3, 1, CheckScope::REFERENCE, CheckSeverity::ERROR, -1),
        ], true, true);

        $filtered = $report->withLanguagesFilteredBy(static fn(int $languageUid): bool => $languageUid !== 1);

        $this->assertSame([0, -1], array_map(static fn(PageCheckFinding $finding): int => $finding->reference->languageUid, $filtered->findings));
        $this->assertSame(7, $filtered->pageId);
        $this->assertTrue($filtered->hasImages);
        $this->assertTrue($filtered->incomplete);
        $this->assertCount(3, $report->findings);
    }
}
