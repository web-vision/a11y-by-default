<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\EventListener;

use FGTCLB\A11yByDefault\Tests\Functional\FormEngine\FormEngineTestTrait;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Backend\Form\Event\ModifyFileReferenceControlsEvent;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FileReferenceHeaderBadgeListenerTest extends FunctionalTestCase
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
     * @param array<string, mixed> $record
     * @param array<string, mixed> $elementData
     */
    private function dispatch(array $record = ['uid' => 1, 'pid' => 1, 'sys_language_uid' => [0]], array $elementData = []): ModifyFileReferenceControlsEvent
    {
        $event = new ModifyFileReferenceControlsEvent(
            ['edit' => '<button></button>'],
            $elementData + ['effectivePid' => 1, 'pageTsConfig' => [], 'isInlineChildExpanded' => false, 'request' => $this->request()],
            $record,
        );
        $this->get(EventDispatcherInterface::class)->dispatch($event);

        return $event;
    }

    #[Test]
    public function addsABadgePerImpactWithTextForUsersWithModuleAccess(): void
    {
        $this->signIn(2);

        $event = $this->dispatch();

        $this->assertTrue($event->hasControl('a11yByDefault'));
        $this->assertStringContainsString('badge', $event->getControl('a11yByDefault'));
        $this->assertStringContainsString('visually-hidden', $event->getControl('a11yByDefault'));
    }

    #[Test]
    public function addsNothingWithoutAccessToTheModule(): void
    {
        $this->signIn(4);

        $this->assertFalse($this->dispatch()->hasControl('a11yByDefault'));
    }

    #[Test]
    public function addsNothingForAnUnsavedReference(): void
    {
        $this->signIn(1);

        $this->assertFalse($this->dispatch(['uid' => 'NEW5f3a', 'pid' => 1])->hasControl('a11yByDefault'));
    }

    #[Test]
    public function addsNothingForADecorativeReference(): void
    {
        $this->signIn(1);
        $this->getConnectionPool()->getConnectionForTable('sys_file_reference')->update(
            'sys_file_reference',
            ['tx_a11ybydefault_decorative' => 1],
            ['uid' => 1],
        );

        $this->assertFalse($this->dispatch()->hasControl('a11yByDefault'));
    }

    #[Test]
    public function addsNothingWhenTheHintFieldIsSwitchedOff(): void
    {
        $this->signIn(1);

        $event = $this->dispatch(elementData: ['pageTsConfig' => ['TCEFORM.' => ['sys_file_reference.' => ['tx_a11ybydefault_hints.' => ['disabled' => '1']]]]]);

        $this->assertFalse($event->hasControl('a11yByDefault'));
    }
}
