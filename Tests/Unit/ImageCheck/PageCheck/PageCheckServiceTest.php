<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckInterface;
use FGTCLB\A11yByDefault\ImageCheck\CheckRegistry;
use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\CollectedReference;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageCheckService;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageLanguageResolver;
use FGTCLB\A11yByDefault\ImageCheck\Subject\CheckSubjectInterface;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileReferenceSubject;
use FGTCLB\A11yByDefault\ImageCheck\SubjectChecker;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Localization\Locale;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;

final class PageCheckServiceTest extends TestCase
{
    /** @var list<string> */
    private array $seenLanguages = [];

    private int $fileCheckCalls = 0;

    private function reference(int $referenceUid, int $fileUid, int $languageUid = 0, bool $decorative = false): CollectedReference
    {
        $file = $this->createMock(File::class);
        $file->method('getUid')->willReturn($fileUid);

        $fileReference = $this->createMock(FileReference::class);
        $fileReference->method('getUid')->willReturn($referenceUid);
        $fileReference->method('getOriginalFile')->willReturn($file);
        $fileReference->method('hasProperty')->willReturn($decorative);
        $fileReference->method('getProperty')->willReturn(1);

        return new CollectedReference($fileReference, 100 + $referenceUid, 'CE', 'Image', $languageUid, false, 'tt_content', 100 + $referenceUid);
    }

    private function check(string $identifier, CheckScope $scope, CheckSeverity|\Throwable $outcome): CheckInterface
    {
        $test = $this;

        return new class ($identifier, $scope, $outcome, $test) implements CheckInterface {
            public function __construct(
                private readonly string $identifier,
                private readonly CheckScope $scope,
                private readonly CheckSeverity|\Throwable $outcome,
                private readonly PageCheckServiceTest $test,
            ) {}

            public function getIdentifier(): string
            {
                return $this->identifier;
            }

            public function getScope(): CheckScope
            {
                return $this->scope;
            }

            public function isEnabled(): bool
            {
                return true;
            }

            public function check(CheckSubjectInterface $subject): CheckResult
            {
                $this->test->record($subject);
                if ($this->outcome instanceof \Throwable) {
                    throw $this->outcome;
                }

                return new CheckResult($this->identifier, $subject->getFileUid(), $subject->getFileReferenceUid(), $this->scope, $this->outcome, 'm');
            }
        };
    }

    public function record(CheckSubjectInterface $subject): void
    {
        if ($subject instanceof FileReferenceSubject) {
            $this->seenLanguages[] = (string)$subject->getLanguageIsoCode();
        } else {
            $this->fileCheckCalls++;
        }
    }

    /**
     * @param list<CheckInterface> $checks
     */
    private function service(array $checks): PageCheckService
    {
        $locale = new Locale('de_DE');
        $language = $this->createMock(SiteLanguage::class);
        $language->method('getLocale')->willReturn($locale);
        $site = $this->createMock(Site::class);
        $site->method('getLanguageById')->willReturn($language);
        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->method('getSiteByPageId')->willReturn($site);

        return new PageCheckService(
            new SubjectChecker(new CheckRegistry($checks), new NullLogger()),
            new PageLanguageResolver($siteFinder),
        );
    }

    #[Test]
    public function dropsOkResultsAndKeepsFindings(): void
    {
        $report = $this->service([
            $this->check('ok-check', CheckScope::REFERENCE, CheckSeverity::OK),
            $this->check('bad-check', CheckScope::REFERENCE, CheckSeverity::ERROR),
        ])->check(1, [$this->reference(1, 9)]);

        $this->assertCount(1, $report->findings);
        $this->assertSame('bad-check', $report->findings[0]->result->checkIdentifier);
        $this->assertTrue($report->hasImages);
        $this->assertFalse($report->incomplete);
    }

    #[Test]
    public function runsFileChecksOncePerFileButAttachesTheFindingToEveryUse(): void
    {
        $report = $this->service([
            $this->check('file-name-convention', CheckScope::FILE, CheckSeverity::WARNING),
        ])->check(1, [$this->reference(1, 9), $this->reference(2, 9)]);

        $this->assertSame(1, $this->fileCheckCalls);
        $this->assertCount(2, $report->findings);
        $this->assertSame(1, $report->getWarningCount());
    }

    #[Test]
    public function passesTheSiteLanguageCodeToTheSubject(): void
    {
        $this->service([
            $this->check('any', CheckScope::REFERENCE, CheckSeverity::OK),
        ])->check(1, [$this->reference(1, 9, 1)]);

        $this->assertSame(['de'], $this->seenLanguages);
    }

    #[Test]
    public function aThrowingCheckMarksTheReportIncompleteAndKeepsOtherFindings(): void
    {
        $report = $this->service([
            $this->check('broken', CheckScope::REFERENCE, new \RuntimeException('boom', 1797253800)),
            $this->check('bad-check', CheckScope::REFERENCE, CheckSeverity::ERROR),
        ])->check(1, [$this->reference(1, 9)]);

        $this->assertTrue($report->incomplete);
        $this->assertCount(1, $report->findings);
    }

    #[Test]
    public function pageWithoutReferencesHasNoImages(): void
    {
        $report = $this->service([])->check(1, []);

        $this->assertFalse($report->hasImages);
        $this->assertSame(CheckSeverity::OK, $report->getStatus());
    }

    #[Test]
    public function aDecorativeReferenceTakesPartInNoCheckOfAnyScope(): void
    {
        $report = $this->service([
            $this->check('reference-check', CheckScope::REFERENCE, CheckSeverity::ERROR),
            $this->check('file-check', CheckScope::FILE, CheckSeverity::WARNING),
        ])->check(1, [$this->reference(1, 9, 0, true)]);

        $this->assertSame([], $report->findings);
        $this->assertSame(0, $this->fileCheckCalls);
        $this->assertSame([], $this->seenLanguages);
        $this->assertTrue($report->hasImages);
    }
}
