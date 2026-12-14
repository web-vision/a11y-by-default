<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\FileName;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Configuration\PhpExtensionAvailability;
use FGTCLB\A11yByDefault\FileName\FileNameConventionAnalyzer;
use FGTCLB\A11yByDefault\FileName\FileNameConventionMatch;
use FGTCLB\A11yByDefault\FileName\FileNameWarningMessageFactoryInterface;
use FGTCLB\A11yByDefault\FileName\FileNameWarningService;
use FGTCLB\A11yByDefault\FileName\RenameWarningListener;
use FGTCLB\A11yByDefault\FileName\UploadWarningListener;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageQueue;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Resource\Event\AfterFileCommandProcessedEvent;
use TYPO3\CMS\Core\Resource\Event\AfterFileRenamedEvent;
use TYPO3\CMS\Core\Resource\File;

final class WarningListenersTest extends TestCase
{
    private FileNameWarningService $service;
    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
    }

    private function queue(string $switch): FlashMessageQueue&MockObject
    {
        $configuration = $this->createMock(ExtensionConfiguration::class);
        $configuration->method('get')->willReturn(['features' => ['fileNameCheck' => $switch]]);
        $queue = $this->createMock(FlashMessageQueue::class);
        $this->service = $this->serviceFor($configuration, $queue);

        return $queue;
    }

    private function serviceFor(ExtensionConfiguration $configuration, FlashMessageQueue $queue): FileNameWarningService
    {
        $flashMessageService = $this->createMock(FlashMessageService::class);
        $flashMessageService->method('getMessageQueueByIdentifier')->willReturn($queue);
        $factory = new class () implements FileNameWarningMessageFactoryInterface {
            public function createWarning(string $fileName, FileNameConventionMatch $match): FlashMessage
            {
                return new FlashMessage($fileName, 'title');
            }
        };

        return new FileNameWarningService(
            new FeatureToggles($configuration, $this->createMock(PhpExtensionAvailability::class)),
            new FileNameConventionAnalyzer(),
            $flashMessageService,
            $factory,
        );
    }

    private function file(string $name): File
    {
        $file = $this->createMock(File::class);
        $file->method('getMimeType')->willReturn('image/jpeg');
        $file->method('getName')->willReturn($name);

        return $file;
    }

    private function backendRequest(): ServerRequestInterface
    {
        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getAttribute')->willReturnCallback(
            static fn(string $name): mixed => $name === 'applicationType' ? SystemEnvironmentBuilder::REQUESTTYPE_BE : null,
        );

        return $request;
    }

    #[Test]
    public function uploadWarnsForEveryUploadedFileWhenTheSwitchIsOn(): void
    {
        $queue = $this->queue('1');
        $queue->expects($this->exactly(2))->method('enqueue');

        (new UploadWarningListener($this->service))(new AfterFileCommandProcessedEvent(
            ['upload' => ['target' => '1:/']],
            [$this->file('IMG_1.jpg'), $this->file('DSC_2.jpg'), $this->file('team.jpg')],
            'cancel',
        ));
    }

    #[Test]
    public function uploadIgnoresAnOffSwitch(): void
    {
        $queue = $this->queue('0');
        $queue->expects($this->never())->method('enqueue');

        (new UploadWarningListener($this->service))(new AfterFileCommandProcessedEvent(
            ['upload' => ['target' => '1:/']],
            [$this->file('IMG_1.jpg')],
            'cancel',
        ));
    }

    #[Test]
    public function uploadIgnoresOtherCommandsEvenWhenTheSwitchIsOn(): void
    {
        $queue = $this->queue('1');
        $queue->expects($this->never())->method('enqueue');

        (new UploadWarningListener($this->service))(new AfterFileCommandProcessedEvent(
            ['delete' => ['data' => '1:/a']],
            [$this->file('IMG_1.jpg')],
            'cancel',
        ));
    }

    #[Test]
    public function renameWarnsInABackendRequestWhenTheSwitchIsOn(): void
    {
        $queue = $this->queue('1');
        $queue->expects($this->once())->method('enqueue');
        $GLOBALS['TYPO3_REQUEST'] = $this->backendRequest();

        (new RenameWarningListener($this->service))(
            new AfterFileRenamedEvent($this->file('IMG_4711.jpg'), 'old.jpg'),
        );
    }

    #[Test]
    public function renameStaysSilentWhenTheSwitchIsOff(): void
    {
        $queue = $this->queue('0');
        $queue->expects($this->never())->method('enqueue');
        $GLOBALS['TYPO3_REQUEST'] = $this->backendRequest();

        (new RenameWarningListener($this->service))(
            new AfterFileRenamedEvent($this->file('IMG_4711.jpg'), 'old.jpg'),
        );
    }

    #[Test]
    public function renameStaysSilentOutsideABackendRequest(): void
    {
        $queue = $this->queue('1');
        $queue->expects($this->never())->method('enqueue');

        (new RenameWarningListener($this->service))(
            new AfterFileRenamedEvent($this->file('IMG_4711.jpg'), 'old.jpg'),
        );
    }
}
