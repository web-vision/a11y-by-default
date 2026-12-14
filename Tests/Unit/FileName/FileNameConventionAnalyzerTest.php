<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\FileName;

use FGTCLB\A11yByDefault\Event\BeforeFileNameConventionConfigurationEvent;
use FGTCLB\A11yByDefault\FileName\FileNameConventionAnalyzer;
use FGTCLB\A11yByDefault\FileName\FileNameConventionPattern;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;

final class FileNameConventionAnalyzerTest extends TestCase
{
    private FileNameConventionAnalyzer $analyzer;

    protected function setUp(): void
    {
        $this->analyzer = new FileNameConventionAnalyzer();
    }

    #[Test]
    public function detectsCameraPrefixedFileName(): void
    {
        $this->assertSame(
            FileNameConventionPattern::CAMERA,
            $this->analyzer->analyze('IMG_1234.jpg'),
        );
    }

    #[Test]
    public function detectsCameraTimestampFileName(): void
    {
        $this->assertSame(
            FileNameConventionPattern::CAMERA,
            $this->analyzer->analyze('20170615_163136.jpg'),
        );
    }

    #[Test]
    public function detectsNumericOnlyFileName(): void
    {
        $this->assertSame(
            FileNameConventionPattern::NUMERIC,
            $this->analyzer->analyze('123456.png'),
        );
    }

    #[Test]
    public function detectsRandomHashFileName(): void
    {
        $this->assertSame(
            FileNameConventionPattern::HASH,
            $this->analyzer->analyze('a3f9c81e0b7d.jpg'),
        );
    }

    #[Test]
    public function detectsGenericFileName(): void
    {
        $this->assertSame(
            FileNameConventionPattern::GENERIC,
            $this->analyzer->analyze('screenshot.png'),
        );
    }

    #[Test]
    public function returnsNullForDescriptiveFileName(): void
    {
        $this->assertNull($this->analyzer->analyze('team-photo-2026-conference.jpg'));
    }

    #[Test]
    public function returnsNullForAnotherDescriptiveFileName(): void
    {
        $this->assertNull($this->analyzer->analyze('product-blue-widget-front-view.png'));
    }

    #[Test]
    #[DataProvider('dateNames')]
    public function detectsADateAsFileName(string $fileName): void
    {
        $this->assertSame(FileNameConventionPattern::DATE, $this->analyzer->analyze($fileName));
    }

    /**
     * @return \Generator<string, array{string}>
     */
    public static function dateNames(): \Generator
    {
        yield 'iso with dashes' => ['2024-05-12.jpg'];
        yield 'iso with underscores' => ['2024_05_12.png'];
        yield 'german with dots' => ['12.05.2024.jpg'];
        yield 'german with dashes' => ['12-05-2024.jpg'];
    }

    #[Test]
    public function anImpossibleDateIsNotADate(): void
    {
        $this->assertNotSame(FileNameConventionPattern::DATE, $this->analyzer->analyze('2024-13-45.jpg'));
    }

    #[Test]
    public function aDateWithADescriptionIsFine(): void
    {
        $this->assertNull($this->analyzer->analyze('2024-05-12-summer-festival.jpg'));
    }

    #[Test]
    #[DataProvider('countedNames')]
    public function detectsAGenericWordWithACounter(string $fileName, ?int $counter): void
    {
        $match = $this->analyzer->match($fileName);

        $this->assertNotNull($match);
        $this->assertSame(FileNameConventionPattern::GENERIC, $match->pattern);
        $this->assertSame($counter, $match->counter);
    }

    /**
     * @return \Generator<string, array{string, int|null}>
     */
    public static function countedNames(): \Generator
    {
        yield 'plain word' => ['bild.jpg', null];
        yield 'dash' => ['bild-1.jpg', 1];
        yield 'underscore and zero' => ['image_02.png', 2];
        yield 'brackets' => ['Foto (3).jpg', 3];
        yield 'direct' => ['banner4.jpg', 4];
    }

    #[Test]
    public function aGenericWordInsideADescriptiveNameIsFine(): void
    {
        $this->assertNull($this->analyzer->analyze('bild-vom-sommerfest.jpg'));
    }

    #[Test]
    public function theEventCanExtendTheWordsAndExpressionsAndDisablePatterns(): void
    {
        $dispatcher = new class () implements EventDispatcherInterface {
            public int $calls = 0;

            public function dispatch(object $event): object
            {
                assert($event instanceof BeforeFileNameConventionConfigurationEvent);
                $this->calls++;
                $event->addGenericWords(['Teaser']);
                $event->addGenericExpression('/^pressefoto/i');
                $event->disablePattern(FileNameConventionPattern::HASH);

                return $event;
            }
        };
        $analyzer = new FileNameConventionAnalyzer($dispatcher);

        $this->assertSame(FileNameConventionPattern::GENERIC, $analyzer->analyze('teaser-2.jpg'));
        $this->assertSame(FileNameConventionPattern::GENERIC, $analyzer->analyze('Pressefoto_Rathaus.jpg'));
        $this->assertNull($analyzer->analyze('deadbeef1234.jpg'));
        $this->assertSame(FileNameConventionPattern::CAMERA, $analyzer->analyze('IMG_4711.jpg'));
        $this->assertSame(1, $dispatcher->calls, 'The convention is assembled once');
    }

    #[Test]
    public function theEventCanReplaceTheWordsAndDisableTheGenericPattern(): void
    {
        $replace = new FileNameConventionAnalyzer(new class () implements EventDispatcherInterface {
            public function dispatch(object $event): object
            {
                assert($event instanceof BeforeFileNameConventionConfigurationEvent);
                $event->setGenericWords(['teaser']);

                return $event;
            }
        });
        $off = new FileNameConventionAnalyzer(new class () implements EventDispatcherInterface {
            public function dispatch(object $event): object
            {
                assert($event instanceof BeforeFileNameConventionConfigurationEvent);
                $event->disablePattern(FileNameConventionPattern::GENERIC);

                return $event;
            }
        });

        $this->assertNull($replace->analyze('bild.jpg'));
        $this->assertSame(FileNameConventionPattern::GENERIC, $replace->analyze('teaser.jpg'));
        $this->assertNull($off->analyze('bild.jpg'));
    }
}
