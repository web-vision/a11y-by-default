<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\FormEngine;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\Container\NoTabsContainer;
use TYPO3\CMS\Backend\Form\Container\TabsContainer;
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
}
