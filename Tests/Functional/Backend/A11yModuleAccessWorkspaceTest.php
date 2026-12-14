<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Backend;

use Composer\InstalledVersions;
use FGTCLB\A11yByDefault\Backend\A11yModuleAccess;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class A11yModuleAccessWorkspaceTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'a11y_by_default' => [
                'features' => ['workspaces' => '1'],
            ],
        ],
    ];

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
    public function grantsAUserWithTheModuleAccessInAWorkspace(): void
    {
        $this->setUpBackendUser(2);
        $GLOBALS['BE_USER']->workspace = 1;
        $subject = $this->get(A11yModuleAccess::class);

        $this->assertTrue($subject->isGranted($GLOBALS['BE_USER']));
    }

    #[Test]
    public function deniesAUserWithoutAccessToAnyWorkspace(): void
    {
        $this->setUpBackendUser(2);
        $GLOBALS['BE_USER']->workspace = -99;
        $subject = $this->get(A11yModuleAccess::class);

        $this->assertFalse($subject->isGranted($GLOBALS['BE_USER']));
    }

    #[Test]
    public function aWorkspaceGrantsNothingToAUserWithoutTheModule(): void
    {
        $this->setUpBackendUser(3);
        $GLOBALS['BE_USER']->workspace = 1;
        $subject = $this->get(A11yModuleAccess::class);

        $this->assertFalse($subject->isGranted($GLOBALS['BE_USER']));
    }
}
