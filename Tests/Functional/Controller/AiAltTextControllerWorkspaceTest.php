<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Controller;

use Composer\InstalledVersions;
use FGTCLB\A11yByDefault\AltText\AltTextAccess;
use FGTCLB\A11yByDefault\AltText\AltTextGenerator;
use FGTCLB\A11yByDefault\AltText\AltTextPromptBuilder;
use FGTCLB\A11yByDefault\AltText\AltTextRequestResolver;
use FGTCLB\A11yByDefault\AltText\RecordLanguageResolver;
use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Controller\AiAltTextController;
use FGTCLB\A11yByDefault\Imaging\GdImagePreprocessor;
use FGTCLB\A11yByDefault\Vision\ImageDescriptionResult;
use FGTCLB\A11yByDefault\Vision\VisionProviderInterface;
use FGTCLB\A11yByDefault\Vision\VisionServiceFactory;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * With EXT:workspaces loaded: the route follows the access to the Accessibility module, which is open in every
 * workspace. As in AiAltTextControllerTest the vision provider is faked, no vision API is called.
 */
final class AiAltTextControllerWorkspaceTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Images/dummy.jpg' => 'fileadmin/dummy.jpg',
    ];

    protected array $configurationToUseInTestInstance = [
        'GFX' => [
            'processor_enabled' => false,
        ],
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
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['a11y_by_default']['features']['aiAltText'] = '1';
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
    public function generatesAltTextForAUserWithModuleAccessInAWorkspace(): void
    {
        // be_user 2 is a non-admin editor with the module, a member of workspace 1.
        $this->setUpBackendUser(2);
        $GLOBALS['BE_USER']->setWorkspace(1);
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect(1));
        $this->assertSame(1, $GLOBALS['BE_USER']->workspace, 'The editor works in the workspace.');
        $provider = $this->createMock(VisionProviderInterface::class);
        $provider->method('describeImage')->willReturn(new ImageDescriptionResult('A description.', 'fake', 'fake-model', 1));
        $provider->method('getProviderName')->willReturn('ollama');
        $provider->method('isAvailable')->willReturn(true);
        $subject = new AiAltTextController(
            $this->get(FeatureToggles::class),
            new AltTextRequestResolver(
                $this->get(ResourceFactory::class),
                $this->get(ConnectionPool::class),
                new NullLogger(),
                $this->get(AltTextAccess::class),
            ),
            new AltTextGenerator(
                new VisionServiceFactory([$provider], $this->get(FeatureToggles::class)),
                $this->get(RecordLanguageResolver::class),
                $this->get(AltTextPromptBuilder::class),
                $this->get(GdImagePreprocessor::class),
            ),
            new NullLogger(),
        );

        $response = $subject->generateAction(
            // Reference uid 1 sits on page 1, which grants perms_everybody = 31.
            (new ServerRequest())->withQueryParams(['recordUid' => 1, 'recordTable' => 'sys_file_reference'])
        );

        $this->assertSame(200, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('A description.', $body['altText']);
    }
}
