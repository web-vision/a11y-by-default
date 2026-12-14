<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\FormEngine;

use FGTCLB\A11yByDefault\FormEngine\Element\ReferenceHintsElement;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Renders through the real NodeFactory: that proves the nodeRegistry entry and the DI wiring of the element.
 */
final class ReferenceHintsElementTest extends FunctionalTestCase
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
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function render(array $row = ['uid' => 1, 'sys_language_uid' => [0]]): array
    {
        return $this->createNode([
            'renderType' => 'a11yByDefaultHints',
            'tableName' => 'sys_file_reference',
            'databaseRow' => $row,
            'effectivePid' => 1,
            'fieldName' => 'tx_a11ybydefault_hints',
            'parameterArray' => ['itemFormElName' => 'data[sys_file_reference][1][tx_a11ybydefault_hints]', 'fieldConf' => ['config' => []]],
            'request' => $this->request(),
        ])->render();
    }

    #[Test]
    public function isRegisteredAsANode(): void
    {
        $this->signIn(1);

        $this->assertInstanceOf(ReferenceHintsElement::class, $this->createNode([
            'renderType' => 'a11yByDefaultHints',
            'tableName' => 'sys_file_reference',
            'databaseRow' => ['uid' => 1],
            'parameterArray' => ['fieldConf' => ['config' => []]],
        ]));
    }

    #[Test]
    public function showsTheFindingsOfASavedReference(): void
    {
        $this->signIn(2);

        $result = $this->render();

        $this->assertStringContainsString('callout-warning', $result['html']);
        $this->assertStringContainsString('badge', $result['html']);
        $this->assertTrue($result['labelHasBeenHandled']);
    }

    #[Test]
    public function showsNothingWithoutAccessToTheModule(): void
    {
        $this->signIn(4);

        $this->assertSame('', $this->render()['html']);
    }

    #[Test]
    public function showsNothingForAReferenceWithoutFindings(): void
    {
        $this->signIn(1);
        $this->getConnectionPool()->getConnectionForTable('sys_file_reference')->update(
            'sys_file_reference',
            ['alternative' => 'A dog catching a ball in a park'],
            ['uid' => 1],
        );

        $this->assertSame('', $this->render()['html']);
    }

    #[Test]
    public function showsNothingForADecorativeReference(): void
    {
        $this->signIn(1);
        $this->getConnectionPool()->getConnectionForTable('sys_file_reference')->update(
            'sys_file_reference',
            ['tx_a11ybydefault_decorative' => 1],
            ['uid' => 1],
        );

        $this->assertSame('', $this->render()['html']);
    }

    #[Test]
    public function showsNothingForAnUnsavedReference(): void
    {
        $this->signIn(1);

        $this->assertSame('', $this->render(['uid' => 'NEW5f3a', 'sys_language_uid' => [0]])['html']);
    }
}
