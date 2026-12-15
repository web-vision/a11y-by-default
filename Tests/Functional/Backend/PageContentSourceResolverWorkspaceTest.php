<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Backend;

use Composer\InstalledVersions;
use FGTCLB\A11yByDefault\Backend\PageContent\PageContentKind;
use FGTCLB\A11yByDefault\Backend\PageContent\PageContentSourceResolver;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\VisibilityAspect;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * With EXT:workspaces loaded: the workspace version of the page decides what the page is.
 */
final class PageContentSourceResolverWorkspaceTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected function setUp(): void
    {
        if (!InstalledVersions::isInstalled('typo3/cms-workspaces')) {
            $this->markTestSkipped('typo3/cms-workspaces is not installed.');
        }
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Backend/PageModuleLanguages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Backend/ScanPreviewUriWorkspace.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/developer_corner_be_users.csv');
        $this->setUpBackendUser(1);
        $this->get(Context::class)->setAspect('visibility', new VisibilityAspect(true, true, false, true));
    }

    protected function tearDown(): void
    {
        if (!InstalledVersions::isInstalled('typo3/cms-workspaces')) {
            return;
        }
        parent::tearDown();
    }

    #[Test]
    public function aPageThatIsAFolderInTheWorkspaceHasNoFrontendThere(): void
    {
        $GLOBALS['BE_USER']->workspace = 1;
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect(1));
        $subject = $this->get(PageContentSourceResolver::class);

        $this->assertSame(PageContentKind::NoFrontend, $subject->resolve(25)->kind);
    }

    #[Test]
    public function thePageThatIsAFolderInTheWorkspaceIsScannedInTheLiveWorkspace(): void
    {
        $subject = $this->get(PageContentSourceResolver::class);

        $this->assertSame(PageContentKind::OwnContent, $subject->resolve(25)->kind);
    }
}
