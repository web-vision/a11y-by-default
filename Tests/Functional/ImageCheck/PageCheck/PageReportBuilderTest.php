<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\Backend\A11yModuleAccess;
use FGTCLB\A11yByDefault\ImageCheck\CheckInterface;
use FGTCLB\A11yByDefault\ImageCheck\CheckRegistry;
use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageCheckService;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageImageReferenceCollector;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageLanguageResolver;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageReportAccess;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageReportBuilder;
use FGTCLB\A11yByDefault\ImageCheck\Subject\CheckSubjectInterface;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileReferenceSubject;
use FGTCLB\A11yByDefault\ImageCheck\SubjectChecker;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageReportBuilderTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'a11y_by_default',
    ];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/ImageCheck/Images/dummy.jpg' => 'fileadmin/dummy.jpg',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/ImageCheck/Database/PageReportScenario.csv');
    }

    /**
     * The real backend bootstrap sets $GLOBALS['LANG'], which BackendUtility helpers
     * used by the collector rely on; a functional test has to do that itself.
     */
    private function setUpBackendUserWithLanguage(int $uid): BackendUserAuthentication
    {
        $backendUser = $this->setUpBackendUser($uid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        return $backendUser;
    }

    #[Test]
    public function returnsForbiddenWithoutPageAccess(): void
    {
        $backendUser = $this->setUpBackendUserWithLanguage(2);

        $outcome = $this->get(PageReportBuilder::class)->build(2, $backendUser);

        $this->assertSame(PageReportAccess::Forbidden, $outcome->access);
        $this->assertNull($outcome->report);
    }

    #[Test]
    public function returnsForbiddenForPageInMountWithoutReadPermission(): void
    {
        $backendUser = $this->setUpBackendUserWithLanguage(2);

        $outcome = $this->get(PageReportBuilder::class)->build(8, $backendUser);

        $this->assertSame(PageReportAccess::Forbidden, $outcome->access);
        $this->assertNull($outcome->report);
    }

    #[Test]
    public function returnsForbiddenForARestrictedPageOfAnotherRoot(): void
    {
        $backendUser = $this->setUpBackendUserWithLanguage(2);

        $outcome = $this->get(PageReportBuilder::class)->build(2, $backendUser);

        $this->assertSame(PageReportAccess::Forbidden, $outcome->access);
    }

    #[Test]
    public function returnsForbiddenWithoutTheModuleAccessEvenForAReadablePage(): void
    {
        $backendUser = $this->setUpBackendUserWithLanguage(4);

        $outcome = $this->get(PageReportBuilder::class)->build(1, $backendUser);

        $this->assertSame(PageReportAccess::Forbidden, $outcome->access);
        $this->assertNull($outcome->report);
    }

    #[Test]
    public function returnsReportForReadablePage(): void
    {
        $backendUser = $this->setUpBackendUserWithLanguage(1);

        $outcome = $this->get(PageReportBuilder::class)->build(1, $backendUser);

        $this->assertSame(PageReportAccess::Ready, $outcome->access);
        $this->assertNotNull($outcome->report);
        $this->assertSame(1, $outcome->report->pageId);
        $this->assertCount(1, $outcome->report->findings);
        $this->assertSame('missing-alt-text', $outcome->report->findings[0]->result->checkIdentifier);
    }

    #[Test]
    public function checksThePageInTheWorkspaceOfTheContext(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/ImageCheck/Database/PageReportWorkspaceScenario.csv');
        $backendUser = $this->setUpBackendUserWithLanguage(1);
        $builder = $this->get(PageReportBuilder::class);

        $live = $builder->build(7, $backendUser);
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect(1));
        $draft = $builder->build(7, $backendUser);

        $this->assertNotNull($live->report);
        $this->assertNotNull($draft->report);
        $this->assertSame([], $live->report->findings);
        $this->assertCount(1, $draft->report->findings);
        $this->assertSame(70, $draft->report->findings[0]->reference->recordUid);
    }

    #[Test]
    public function checksOnlyTheImagesOfTheRequestedContentElement(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/ImageCheck/Database/PageIssuesLanguageScenario.csv');
        $backendUser = $this->setUpBackendUserWithLanguage(1);
        $spy = new class () implements CheckInterface {
            /** @var list<int> */
            public array $checkedReferences = [];

            public function getIdentifier(): string
            {
                return 'spy';
            }

            public function getScope(): CheckScope
            {
                return CheckScope::REFERENCE;
            }

            public function isEnabled(): bool
            {
                return true;
            }

            public function check(CheckSubjectInterface $subject): CheckResult
            {
                if ($subject instanceof FileReferenceSubject) {
                    $this->checkedReferences[] = $subject->getFileReferenceUid();
                }

                return new CheckResult('spy', 0, 0, CheckScope::REFERENCE, CheckSeverity::OK, '');
            }
        };
        $builder = new PageReportBuilder(
            $this->get(A11yModuleAccess::class),
            $this->get(PageImageReferenceCollector::class),
            new PageCheckService(
                new SubjectChecker(new CheckRegistry([$spy]), new NullLogger()),
                $this->get(PageLanguageResolver::class),
            ),
            $this->get(Context::class),
        );

        $builder->build(6, $backendUser, 60);

        // Page 6 also holds 61 and 62; filtering the findings afterwards would
        // check their images for nothing.
        $this->assertSame([60], $spy->checkedReferences);
    }
}
