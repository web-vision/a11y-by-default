<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\FormEngine;

use FGTCLB\A11yByDefault\Backend\A11yModuleAccess;
use FGTCLB\A11yByDefault\FormEngine\Container\ContentElementFindingsBox;
use FGTCLB\A11yByDefault\ImageCheck\CheckInterface;
use FGTCLB\A11yByDefault\ImageCheck\CheckRegistry;
use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\FindingLineFactory;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageCheckService;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageImageReferenceCollector;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageLanguageResolver;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageReportBuilder;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\TranslatedMetadataOverlay;
use FGTCLB\A11yByDefault\ImageCheck\Subject\CheckSubjectInterface;
use FGTCLB\A11yByDefault\ImageCheck\SubjectChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Backend\Form\Container\NoTabsContainer;
use TYPO3\CMS\Backend\Form\Container\TabsContainer;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\FileRepository;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * FormEngine has to pick the findings containers through the node resolver registered in ext_localconf.php, and
 * only for users who may open the accessibility module.
 */
final class ContentElementFindingsBoxTest extends FunctionalTestCase
{
    use FormEngineTestTrait;

    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/ImageCheck/Images/dummy.jpg' => 'fileadmin/dummy.jpg',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importScenario();
    }

    /**
     * The smallest form the core containers render: one tab, one field.
     *
     * @return array<string, mixed>
     */
    private function formData(string $renderType, int $uid = 1): array
    {
        return [
            'renderType' => $renderType,
            'tableName' => 'tt_content',
            'command' => 'edit',
            'isInlineChild' => false,
            'vanillaUid' => $uid,
            'effectivePid' => 1,
            'databaseRow' => ['uid' => $uid, 'header' => 'Hello', 'sys_language_uid' => [0]],
            'processedTca' => ['columns' => ['header' => ['label' => 'Header', 'config' => ['type' => 'none']]]],
            'fieldsArray' => ['--div--;General', 'header'],
            'inlineStructure' => [],
            'isOnSymmetricSide' => false,
            'pageTsConfig' => [],
            'elementBaseName' => '',
            'request' => $this->request(),
        ];
    }

    /**
     * @return array<string, array{string, class-string}>
     */
    public static function containers(): array
    {
        return [
            'with tabs' => ['tabsContainer', TabsContainer::class],
            'without tabs' => ['noTabsContainer', NoTabsContainer::class],
        ];
    }

    #[Test]
    public function namesTheImageOnceInFrontOfTheMessage(): void
    {
        $this->signIn(2);
        $html = $this->createNode($this->formData('tabsContainer'))->render()['html'];

        preg_match('#<ul class="list-unstyled mb-0">(.*?)</ul>#s', $html, $list);
        $text = trim((string)preg_replace('/\s+/', ' ', strip_tags($list[1] ?? '')));
        $imageLabel = $GLOBALS['LANG']->sL('LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_formengine.xlf:box.image');

        $this->assertSame(1, substr_count($text, 'dummy.jpg'), $text);
        $this->assertStringContainsString($imageLabel . ' dummy.jpg: ', $text);
        $this->assertStringEndsNotWith(')', $text);
    }

    #[Test]
    #[DataProvider('containers')]
    public function rendersTheBoxWithTheFindingsAboveTheCoreContainer(string $renderType, string $coreClass): void
    {
        $this->signIn(2);
        $core = $this->createNode(array_replace($this->formData($renderType), ['isInlineChild' => true]));
        $this->assertSame($coreClass, $core::class);
        $node = $this->createNode($this->formData($renderType));

        $this->assertNotSame(TabsContainer::class, $node::class);
        $this->assertNotSame(NoTabsContainer::class, $node::class);
        $this->assertTrue(is_subclass_of($node, $coreClass));
        $html = $node->render()['html'];

        $this->assertStringContainsString('<section class="callout callout-warning"', $html);
        $this->assertStringContainsString('dummy.jpg', $html);
        $this->assertStringContainsString($GLOBALS['LANG']->sL('LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_formengine.xlf:box.title.findings'), $html);
        // The box comes first, whatever the core container renders after it.
        $this->assertSame(0, strpos(trim($html), '<section'));
        $this->assertNotSame($core::class, $node::class);
    }

    #[Test]
    #[DataProvider('containers')]
    public function keepsTheCoreContainerWithoutAccessToTheModule(string $renderType, string $coreClass): void
    {
        $this->signIn(4);

        $node = $this->createNode($this->formData($renderType));

        $this->assertSame($coreClass, $node::class);
        $this->assertStringNotContainsString('data-a11y-form-findings', $node->render()['html']);
    }

    #[Test]
    #[DataProvider('containers')]
    public function keepsTheCoreContainerForNestedRecordsAndNewElements(string $renderType, string $coreClass): void
    {
        $this->signIn(1);

        $this->assertSame($coreClass, $this->createNode(array_replace($this->formData($renderType), ['isInlineChild' => true]))::class);
        $this->assertSame($coreClass, $this->createNode(array_replace($this->formData($renderType), ['command' => 'new']))::class);
    }

    #[Test]
    public function showsAGreenBoxWhenTheImagesHaveNoFindings(): void
    {
        $this->signIn(1);
        $this->getConnectionPool()->getConnectionForTable('sys_file_reference')->update(
            'sys_file_reference',
            ['alternative' => 'A dog catching a ball in a park'],
            ['uid' => 1],
        );

        $html = $this->createNode($this->formData('tabsContainer'))->render()['html'];

        $this->assertStringContainsString('<section class="callout callout-success"', $html);
        $this->assertStringContainsString($GLOBALS['LANG']->sL('LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_formengine.xlf:box.title.none'), $html);
    }

    #[Test]
    public function showsNoBoxForAnElementWithoutImages(): void
    {
        $this->signIn(1);

        $html = $this->createNode($this->formData('tabsContainer', 99))->render()['html'];

        $this->assertStringNotContainsString('data-a11y-form-findings', $html);
    }

    #[Test]
    public function keepsTheCoreFormAndShowsTheIncompleteBoxWhenTheReportCannotBeBuilt(): void
    {
        $this->signIn(1);
        $connectionPool = new class () extends ConnectionPool {
            public function getQueryBuilderForTable(string $tableName): never
            {
                throw new BrokenCollaboratorException('The page cannot be read.', 1797256955);
            }
        };
        $this->swapReportBuilder(new PageReportBuilder(
            $this->get(A11yModuleAccess::class),
            new PageImageReferenceCollector(
                $connectionPool,
                $this->get(FileRepository::class),
                $this->get(Context::class),
                new TranslatedMetadataOverlay($connectionPool),
            ),
            $this->get(PageCheckService::class),
            $this->get(Context::class),
        ));

        $html = $this->createNode($this->formData('tabsContainer'))->render()['html'];

        $this->assertStringContainsString('<section class="callout callout-warning"', $html);
        $this->assertStringContainsString($GLOBALS['LANG']->sL('LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_formengine.xlf:box.title.incomplete'), $html);
        $this->assertStringContainsString('Header', $html, 'the core form is still rendered');
    }

    #[Test]
    public function titlesTheBoxAsIncompleteWhenACheckFailedWithoutAnyFinding(): void
    {
        $this->signIn(1);
        $throwingCheck = new class () implements CheckInterface {
            public function getIdentifier(): string
            {
                return 'throwing';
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
                throw new BrokenCollaboratorException('The check is broken.', 1797256969);
            }
        };
        $this->swapReportBuilder(new PageReportBuilder(
            $this->get(A11yModuleAccess::class),
            $this->get(PageImageReferenceCollector::class),
            new PageCheckService(
                new SubjectChecker(new CheckRegistry([$throwingCheck]), new NullLogger()),
                $this->get(PageLanguageResolver::class),
            ),
            $this->get(Context::class),
        ));

        $html = $this->createNode($this->formData('tabsContainer'))->render()['html'];

        $this->assertStringContainsString('<section class="callout callout-warning"', $html);
        $this->assertStringContainsString($GLOBALS['LANG']->sL('LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_formengine.xlf:box.title.incomplete'), $html);
        $this->assertStringNotContainsString($GLOBALS['LANG']->sL('LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_formengine.xlf:box.title.none'), $html);
    }

    private function swapReportBuilder(PageReportBuilder $reportBuilder): void
    {
        $container = $this->getContainer();
        $this->assertInstanceOf(Container::class, $container);
        $container->set(ContentElementFindingsBox::class, new ContentElementFindingsBox(
            $reportBuilder,
            $this->get(FindingLineFactory::class),
            $this->get(BackendViewFactory::class),
            new NullLogger(),
        ));
    }
}
