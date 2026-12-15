<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Backend;

use Composer\InstalledVersions;
use FGTCLB\A11yByDefault\Backend\ScanPreviewUri;
use FGTCLB\A11yByDefault\Frontend\ScanSignature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\VisibilityAspect;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * With EXT:workspaces loaded, as the preview link of a workspace is changed by that extension only.
 */
final class ScanPreviewUriTest extends FunctionalTestCase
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
        $path = Environment::getConfigPath() . '/sites/testing/config.yaml';
        GeneralUtility::mkdir_deep(dirname($path));
        GeneralUtility::writeFile($path, <<<YAML
rootPageId: 1
base: 'http://localhost/'
languages:
  -
    title: English
    enabled: true
    languageId: 0
    base: /
    locale: en_US.UTF-8
  -
    title: German
    enabled: true
    languageId: 1
    base: /de/
    locale: de_DE.UTF-8
YAML, true);
        $this->setUpBackendUser(1);
    }

    protected function tearDown(): void
    {
        if (!InstalledVersions::isInstalled('typo3/cms-workspaces')) {
            return;
        }
        parent::tearDown();
    }

    private function workInWorkspace(int $workspaceId): void
    {
        $GLOBALS['BE_USER']->workspace = $workspaceId;
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect($workspaceId));
        // What the backend application sets for every backend request: hidden and scheduled pages are found.
        $this->get(Context::class)->setAspect('visibility', new VisibilityAspect(true, true, false, true));
    }

    /**
     * The address carries the signature of the scan for the backend user of the test and the page.
     */
    private function withScanSignature(string $uri, int $pageId): string
    {
        $signature = (new ScanSignature(new HashService()))->forPage(1, $pageId);

        return $uri . (str_contains($uri, '?') ? '&' : '?') . 'tx_a11ybydefault_scan=' . $signature;
    }

    #[Test]
    public function linksToTheFrontendPageInTheLiveWorkspace(): void
    {
        $subject = $this->get(ScanPreviewUri::class);

        $this->assertSame($this->withScanSignature('http://localhost/translated', 2), $subject->forPage(2, 0));
        $this->assertSame($this->withScanSignature('http://localhost/de/translated-de', 2), $subject->forPage(2, 1));
    }

    /**
     * The preview link of a workspace opens a comparison of the live and the workspace version side by side. A
     * scan of that would report the findings of both.
     */
    #[Test]
    public function linksToTheWorkspaceVersionAloneInAWorkspace(): void
    {
        $this->workInWorkspace(1);
        $subject = $this->get(ScanPreviewUri::class);

        $this->assertSame($this->withScanSignature('http://localhost/translated?ADMCMD_prev=IGNORE', 2), $subject->forPage(2, 0));
        $this->assertSame(
            $this->withScanSignature('http://localhost/de/translated-de?ADMCMD_prev=IGNORE', 2),
            $subject->forPage(2, 1),
        );
    }

    #[Test]
    public function hasNoLinkForAPageThatCannotBePreviewed(): void
    {
        $this->workInWorkspace(1);
        $subject = $this->get(ScanPreviewUri::class);

        $this->assertSame('', $subject->forPage(999, 0));
    }

    /**
     * Where the core offers no preview, there is nothing to scan: the error page of the frontend would be scanned
     * in place of the page.
     */
    #[Test]
    #[DataProvider('pagesWithoutPreviewInAWorkspace')]
    public function hasNoLinkForAPageTheCoreDoesNotPreviewInAWorkspace(int $pageId): void
    {
        $this->workInWorkspace(1);
        $subject = $this->get(ScanPreviewUri::class);

        $this->assertSame('', $subject->forPage($pageId, 0));
    }

    public static function pagesWithoutPreviewInAWorkspace(): \Generator
    {
        yield 'folder' => [
            'pageId' => 20,
        ];
        yield 'page that is a folder in the workspace' => [
            'pageId' => 25,
        ];
        yield 'page deleted in the workspace' => [
            'pageId' => 26,
        ];
    }

    #[Test]
    public function hasNoLinkForAFolderInTheLiveWorkspace(): void
    {
        $subject = $this->get(ScanPreviewUri::class);

        $this->assertSame('', $subject->forPage(20, 0));
    }

    /**
     * The address of the workspace side of the core's preview: the frontend user groups of the live and the
     * workspace version are simulated, so the frontend shows the page and not the site root.
     */
    #[Test]
    #[DataProvider('accessRestrictedPagesInAWorkspace')]
    public function linksToAnAccessRestrictedPageInAWorkspace(int $pageId, string $expected): void
    {
        $this->workInWorkspace(1);
        $subject = $this->get(ScanPreviewUri::class);

        $this->assertSame($this->withScanSignature($expected, $pageId), $subject->forPage($pageId, 0));
    }

    public static function accessRestrictedPagesInAWorkspace(): \Generator
    {
        yield 'page shown at any login' => [
            'pageId' => 21,
            'expected' => 'http://localhost/any-login?ADMCMD_prev=IGNORE&ADMCMD_simUser=5',
        ];
        yield 'page restricted in the workspace version only' => [
            'pageId' => 22,
            'expected' => 'http://localhost/restricted-in-workspace?ADMCMD_prev=IGNORE&ADMCMD_simUser=5',
        ];
        yield 'page restricted in the live version' => [
            'pageId' => 23,
            'expected' => 'http://localhost/restricted-live?ADMCMD_prev=IGNORE&ADMCMD_simUser=5',
        ];
        yield 'page restricted to other groups in the workspace version' => [
            'pageId' => 27,
            'expected' => 'http://localhost/staff?ADMCMD_prev=IGNORE&ADMCMD_simUser=5%2C6',
        ];
    }

    #[Test]
    public function linksToAPageNewInTheWorkspace(): void
    {
        $this->workInWorkspace(1);
        $subject = $this->get(ScanPreviewUri::class);

        $this->assertSame(
            $this->withScanSignature('http://localhost/new-in-workspace?ADMCMD_prev=IGNORE', 24),
            $subject->forPage(24, 0),
        );
    }

    /**
     * A page that is not yet visible is previewed at the time it goes online.
     */
    #[Test]
    public function linksToAScheduledPageAtItsStartTimeInAWorkspace(): void
    {
        $this->workInWorkspace(1);
        $subject = $this->get(ScanPreviewUri::class);

        $this->assertSame(
            $this->withScanSignature('http://localhost/scheduled?ADMCMD_prev=IGNORE&ADMCMD_simTime=2145916800', 28),
            $subject->forPage(28, 0),
        );
    }
}
