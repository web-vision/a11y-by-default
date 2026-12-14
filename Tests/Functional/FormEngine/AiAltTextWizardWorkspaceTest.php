<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\FormEngine;

use Composer\InstalledVersions;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * With EXT:workspaces loaded: the button follows the access to the Accessibility module, which is open in every
 * workspace.
 */
final class AiAltTextWizardWorkspaceTest extends FunctionalTestCase
{
    use FormEngineTestTrait;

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
        // be_user 2 is a non-admin editor with the module who may edit file references, a member of workspace 1.
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/AiAltTextControllerScenario.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Workspace/editor_member_of_workspace.csv');
    }

    protected function tearDown(): void
    {
        if (!InstalledVersions::isInstalled('typo3/cms-workspaces')) {
            return;
        }
        parent::tearDown();
    }

    #[Test]
    public function offersTheButtonToAUserWithModuleAccessInAWorkspace(): void
    {
        $this->signIn(2);
        $GLOBALS['BE_USER']->setWorkspace(1);
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect(1));
        $this->assertSame(1, $GLOBALS['BE_USER']->workspace, 'The editor works in the workspace.');

        $result = $this->createNode([
            'renderType' => 'a11yByDefaultAiAltTextWizard',
            'tableName' => 'sys_file_reference',
            'databaseRow' => ['uid' => 1, 'uid_local' => [['table' => 'sys_file', 'uid' => 1]], 'sys_language_uid' => [0]],
            'effectivePid' => 1,
            'fieldName' => 'alternative',
            'parameterArray' => ['itemFormElName' => 'data[sys_file_reference][1][alternative]', 'fieldConf' => ['config' => []]],
            'request' => $this->request(),
        ])->render();

        $this->assertStringContainsString('t3js-a11y-ai-generate-alt', $result['html']);
        $this->assertCount(1, $result['javaScriptModules']);
    }
}
