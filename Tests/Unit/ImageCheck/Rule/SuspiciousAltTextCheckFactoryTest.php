<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\ImageCheck\Rule;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Configuration\PhpExtensionAvailability;
use FGTCLB\A11yByDefault\Event\BeforeSuspiciousAltTextConfigurationEvent;
use FGTCLB\A11yByDefault\FileName\FileNameConventionAnalyzer;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\Rule\SuspiciousAltTextCheckFactory;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileReferenceSubject;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;

final class SuspiciousAltTextCheckFactoryTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     */
    private function factory(array $config, ?callable $listener = null): SuspiciousAltTextCheckFactory
    {
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(
            static function (object $event) use ($listener): object {
                if ($listener !== null) {
                    $listener($event);
                }

                return $event;
            }
        );

        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willReturn($config);

        return new SuspiciousAltTextCheckFactory(
            $dispatcher,
            new FeatureToggles($extensionConfiguration, $this->createMock(PhpExtensionAvailability::class)),
            new FileNameConventionAnalyzer(),
        );
    }

    private function subject(string $altText, ?string $language): FileReferenceSubject
    {
        $file = $this->createMock(File::class);
        $file->method('getUid')->willReturn(42);
        $file->method('getMimeType')->willReturn('image/jpeg');
        $file->method('getName')->willReturn('x.jpg');

        $properties = ['alternative' => $altText, 'tx_a11ybydefault_decorative' => 0];
        $fileReference = $this->createMock(FileReference::class);
        $fileReference->method('getUid')->willReturn(7);
        $fileReference->method('getOriginalFile')->willReturn($file);
        $fileReference->method('hasProperty')->willReturnCallback(
            static fn(string $key): bool => array_key_exists($key, $properties)
        );
        $fileReference->method('getProperty')->willReturnCallback(
            static fn(string $key): mixed => $properties[$key]
        );

        return new FileReferenceSubject($fileReference, $language);
    }

    #[Test]
    public function shipsGermanDefaultAndEnglishLists(): void
    {
        $check = $this->factory([])->create();

        $this->assertSame(CheckSeverity::WARNING, $check->check($this->subject('Bild', null))->severity);
        $this->assertSame(CheckSeverity::WARNING, $check->check($this->subject('Image of a long description here', 'en'))->severity);
    }

    #[Test]
    public function usesTheConfiguredMinimumLength(): void
    {
        $check = $this->factory(['suspiciousAltTextMinLength' => '20'])->create();

        $result = $check->check($this->subject('A meeting room view', 'en'));

        $this->assertSame(['too-short'], $result->details['patterns'] ?? null);
    }

    #[Test]
    public function defaultMinimumLengthIsFive(): void
    {
        $check = $this->factory([])->create();

        $this->assertSame(CheckSeverity::OK, $check->check($this->subject('Hands', 'en'))->severity);
        $this->assertSame(['too-short'], $check->check($this->subject('Sky', 'en'))->details['patterns'] ?? null);
    }

    #[Test]
    public function listenersCanAddALanguage(): void
    {
        $check = $this->factory([], static function (BeforeSuspiciousAltTextConfigurationEvent $event): void {
            $event->addGenericWords('fr', ['photo']);
        })->create();

        $this->assertSame(['generic'], $check->check($this->subject('Photo', 'fr'))->details['patterns'] ?? null);
    }
}
