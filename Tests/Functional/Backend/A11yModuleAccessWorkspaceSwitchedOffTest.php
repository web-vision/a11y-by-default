<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Backend;

use Composer\InstalledVersions;
use FGTCLB\A11yByDefault\Backend\A11yModuleAccess;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Without the switch `features.workspaces`, the accessibility results stay in the live workspace.
 */
final class A11yModuleAccessWorkspaceSwitchedOffTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected function setUp(): void
    {
        if (!InstalledVersions::isInstalled('typo3/cms-workspaces')) {
            $this->markTestSkipped('typo3/cms-workspaces is not installed.');
        }
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/module_access_be_users.csv');
    }

    protected function tearDown(): void
    {
        if (!InstalledVersions::isInstalled('typo3/cms-workspaces')) {
            return;
        }
        parent::tearDown();
    }

    #[Test]
    public function deniesAUserWithTheModuleAccessInAWorkspace(): void
    {
        $this->setUpBackendUser(2);
        $GLOBALS['BE_USER']->workspace = 1;
        $subject = $this->get(A11yModuleAccess::class);

        $this->assertFalse($subject->isGranted($GLOBALS['BE_USER']));
    }
}
