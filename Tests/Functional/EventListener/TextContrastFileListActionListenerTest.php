<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\EventListener;

use FGTCLB\A11yByDefault\EventListener\TextContrastFileListActionListener;
use FGTCLB\A11yByDefault\TextContrast\TextContrastLabels;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Template\Components\Buttons\GenericButton;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\ResourceInterface;
use TYPO3\CMS\Filelist\Event\ProcessFileListActionsEvent;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class TextContrastFileListActionListenerTest extends FunctionalTestCase
{
    private const ACTION = 'a11yByDefaultTextContrast';

    protected array $coreExtensionsToLoad = [
        'filelist',
    ];

    protected array $testExtensionsToLoad = [
        'a11y_by_default',
    ];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Unit/Fixtures/TextContrast/g05_scrim.png' => 'fileadmin/g05_scrim.png',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'a11y_by_default' => [
                'features' => ['textContrast' => '1'],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/TextContrastScenario.csv');
        // The fixture knows document.txt only as a record; the file list hands
        // the listener a resource that exists on disk.
        file_put_contents($this->instancePath . '/fileadmin/document.txt', 'Plain text.');
    }

    #[Test]
    public function addsActionForImage(): void
    {
        $action = $this->actionFor(2, '1:/g05_scrim.png');

        $this->assertInstanceOf(GenericButton::class, $action);
        $this->assertSame('Check text contrast', $action->getLabel());
        $this->assertSame('button', $action->getAttributes()['type'] ?? null);
        $this->assertSame('1', $action->getAttributes()['data-a11y-text-contrast'] ?? null);
        $this->assertSame('g05_scrim.png', $action->getAttributes()['data-file-name'] ?? null);
        $this->assertNotNull($action->getIcon());
    }

    /**
     * v12/v13 take the dropdown text from the first title="…" in the rendered
     * button and cut that match out; an attribute such as data-dialog-title
     * would be matched first, show the file name and be left broken.
     */
    #[Test]
    public function noAttributeEndsInTitle(): void
    {
        $action = $this->actionFor(2, '1:/g05_scrim.png');

        $this->assertInstanceOf(GenericButton::class, $action);
        $this->assertSame([], array_filter(
            array_keys($action->getAttributes()),
            static fn(string $name): bool => str_ends_with($name, 'title'),
        ));
    }

    #[Test]
    public function loadsTheJavaScriptModuleWithTheAction(): void
    {
        $this->actionFor(2, '1:/g05_scrim.png');

        $this->assertStringContainsString(
            '@fgtclb/a11y-by-default/text-contrast-file-list.js',
            (string)json_encode($this->get(PageRenderer::class)->getJavaScriptRenderer()->toArray(), JSON_UNESCAPED_SLASHES),
        );
    }

    /**
     * Without the label file in TYPO3.lang the dialog falls back to English labels (WCAG 3.1.2).
     */
    #[Test]
    public function loadsTheLabelFileIntoTheInlineLanguageLabels(): void
    {
        $this->actionFor(2, '1:/g05_scrim.png');

        // getState(): the getter of the label files is deprecated since TYPO3 14.3.
        $labelFiles = array_column($this->get(PageRenderer::class)->getState()['inlineLanguageLabelFiles'] ?? [], 'fileRef');
        $this->assertContains(TextContrastLabels::PATH, $labelFiles);
        $languageService = $this->get(LanguageServiceFactory::class)->create('default');
        $this->assertArrayHasKey('textContrast.dialog.title', $languageService->getLabelsFromResource(TextContrastLabels::PATH));
    }

    #[Test]
    public function keepsTheCoreActions(): void
    {
        $this->setUpBackendRequest(2);
        $event = $this->event('1:/g05_scrim.png');

        $this->get(TextContrastFileListActionListener::class)($event);

        $this->assertNotNull($this->action($event, 'info'));
    }

    #[Test]
    public function noActionForNonImage(): void
    {
        $this->assertNull($this->actionFor(2, '1:/document.txt'));
    }

    #[Test]
    public function noActionForFolder(): void
    {
        $this->assertNull($this->actionFor(2, '1:/'));
    }

    #[Test]
    public function noActionWhenDisabled(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['a11y_by_default']['features']['textContrast'] = 0;

        $this->assertNull($this->actionFor(2, '1:/g05_scrim.png'));
    }

    #[Test]
    public function noActionForUserWithoutMetadataEditRight(): void
    {
        $this->assertNull($this->actionFor(3, '1:/g05_scrim.png'));
    }

    private function actionFor(int $userUid, string $identifier): ?object
    {
        $this->setUpBackendRequest($userUid);
        $event = $this->event($identifier);

        $this->get(TextContrastFileListActionListener::class)($event);

        return $this->action($event, self::ACTION);
    }

    /**
     * v14 replaced the action array with two component groups (core #107884);
     * the "info" action stands in for the core's own ones.
     */
    private function event(string $identifier): ProcessFileListActionsEvent
    {
        $resource = $this->get(ResourceFactory::class)->retrieveFileOrFolderObject($identifier);
        $this->assertInstanceOf(ResourceInterface::class, $resource);
        $info = new GenericButton();
        $info->setLabel('Info');

        $eventClass = new \ReflectionClass(ProcessFileListActionsEvent::class);
        $groupClass = 'TYPO3\\CMS\\Backend\\Template\\Components\\ComponentGroup';
        if (!class_exists($groupClass)) {
            return $eventClass->newInstance($resource, ['info' => $info]);
        }

        $secondary = new $groupClass('secondary');
        $secondary->add('info', $info);

        return $eventClass->newInstance(new $groupClass('primary'), $secondary, $resource, $GLOBALS['TYPO3_REQUEST']);
    }

    /**
     * Typed as object: against any one core, PHPStan would rule the other
     * core's branch impossible.
     */
    private function action(object $event, string $name): ?object
    {
        if (method_exists($event, 'getAction')) {
            return $event->getAction($name);
        }
        if (method_exists($event, 'getActionItems')) {
            $action = $event->getActionItems()[$name] ?? null;

            return is_object($action) ? $action : null;
        }

        $this->fail('Unknown ProcessFileListActionsEvent API.');
    }

    private function setUpBackendRequest(int $userUid): void
    {
        $backendUser = $this->setUpBackendUser($userUid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $request = (new ServerRequest('https://localhost/typo3/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        // v14 resolves icon URLs through the request's normalized params.
        $GLOBALS['TYPO3_REQUEST'] = $request->withAttribute(
            'normalizedParams',
            NormalizedParams::createFromRequest($request),
        );
    }
}
