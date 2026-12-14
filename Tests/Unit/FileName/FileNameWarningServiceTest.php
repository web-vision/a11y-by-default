<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\FileName;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Configuration\PhpExtensionAvailability;
use FGTCLB\A11yByDefault\FileName\FileNameConventionAnalyzer;
use FGTCLB\A11yByDefault\FileName\FileNameConventionMatch;
use FGTCLB\A11yByDefault\FileName\FileNameWarningMessageFactoryInterface;
use FGTCLB\A11yByDefault\FileName\FileNameWarningService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageQueue;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Resource\File;

final class FileNameWarningServiceTest extends TestCase
{
    /**
     * @return array{FileNameWarningService, FlashMessageQueue&MockObject}
     */
    private function service(string $switch): array
    {
        $configuration = $this->createMock(ExtensionConfiguration::class);
        $configuration->method('get')->willReturn(['features' => ['fileNameCheck' => $switch]]);

        $queue = $this->createMock(FlashMessageQueue::class);
        $flashMessageService = $this->createMock(FlashMessageService::class);
        $flashMessageService->method('getMessageQueueByIdentifier')->willReturn($queue);

        $factory = new class () implements FileNameWarningMessageFactoryInterface {
            public function createWarning(string $fileName, FileNameConventionMatch $match): FlashMessage
            {
                return new FlashMessage($fileName . ':' . $match->pattern->value, 'title');
            }
        };

        return [
            new FileNameWarningService(
                new FeatureToggles($configuration, $this->createMock(PhpExtensionAvailability::class)),
                new FileNameConventionAnalyzer(),
                $flashMessageService,
                $factory,
            ),
            $queue,
        ];
    }

    private function file(string $name, string $mimeType = 'image/jpeg'): File
    {
        $file = $this->createMock(File::class);
        $file->method('getMimeType')->willReturn($mimeType);
        $file->method('getName')->willReturn($name);

        return $file;
    }

    #[Test]
    public function warnsWhenTheSwitchIsOn(): void
    {
        [$service, $queue] = $this->service('1');
        $queue->expects($this->once())->method('enqueue')->with($this->callback(
            static fn(FlashMessage $message): bool => $message->getMessage() === 'IMG_4711.jpg:camera',
        ));

        $service->checkAndWarn($this->file('IMG_4711.jpg'));
    }

    #[Test]
    public function staysSilentWhenTheSwitchIsOff(): void
    {
        [$service, $queue] = $this->service('0');
        $queue->expects($this->never())->method('enqueue');

        $service->checkAndWarn($this->file('IMG_4711.jpg'));
    }

    #[Test]
    public function staysSilentForADescriptiveNameAndForNonImages(): void
    {
        [$service, $queue] = $this->service('1');
        $queue->expects($this->never())->method('enqueue');

        $service->checkAndWarn($this->file('team-photo.jpg'));
        $service->checkAndWarn($this->file('IMG_4711.pdf', 'application/pdf'));
    }
}
