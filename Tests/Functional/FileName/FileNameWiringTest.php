<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\FileName;

use FGTCLB\A11yByDefault\FileName\FileNameConventionMatch;
use FGTCLB\A11yByDefault\FileName\FileNameConventionPattern;
use FGTCLB\A11yByDefault\FileName\FileNameWarningMessageFactoryInterface;
use FGTCLB\A11yByDefault\FileName\RenameWarningListener;
use FGTCLB\A11yByDefault\FileName\UploadWarningListener;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Resource\Event\AfterFileCommandProcessedEvent;
use TYPO3\CMS\Core\Resource\Event\AfterFileRenamedEvent;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FileNameWiringTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    #[Test]
    public function theUploadListenerIsAttachedToItsEvent(): void
    {
        $event = new AfterFileCommandProcessedEvent([], [], 'cancel');

        $this->assertContainsListener($event, UploadWarningListener::class);
    }

    #[Test]
    public function theRenameListenerIsAttachedToItsEvent(): void
    {
        $event = new AfterFileRenamedEvent($this->createMock(File::class), 'old.jpg');

        $this->assertContainsListener($event, RenameWarningListener::class);
    }

    #[Test]
    public function theMessageFactoryResolvesAndBuildsAWarningWithTheFileName(): void
    {
        $factory = $this->get(FileNameWarningMessageFactoryInterface::class);

        $message = $factory->createWarning('IMG_4711.jpg', new FileNameConventionMatch(FileNameConventionPattern::CAMERA));

        $this->assertStringContainsString('IMG_4711.jpg', $message->getMessage());
        $this->assertNotSame('', $message->getTitle());
    }

    private function assertContainsListener(object $event, string $listenerClass): void
    {
        $classes = [];
        foreach ($this->get(ListenerProvider::class)->getListenersForEvent($event) as $listener) {
            $classes[] = is_array($listener) ? get_class($listener[0]) : get_class($listener);
        }

        $this->assertContains($listenerClass, $classes);
    }
}
