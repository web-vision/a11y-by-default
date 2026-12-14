<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\FileName;

use FGTCLB\A11yByDefault\Event\BeforeFileNameConventionConfigurationEvent;
use FGTCLB\A11yByDefault\FileName\FileNameConventionAnalyzer;
use FGTCLB\A11yByDefault\FileName\FileNameConventionPattern;
use FGTCLB\A11yByDefault\FileName\FileNameTransliteratorInterface;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FileNameConventionAnalyzerTransliterationTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    #[Test]
    public function aGenericWordIsMatchedTransliteratedAsFalStoresIt(): void
    {
        $analyzer = new FileNameConventionAnalyzer(new class () implements EventDispatcherInterface {
            public function dispatch(object $event): object
            {
                assert($event instanceof BeforeFileNameConventionConfigurationEvent);
                $event->addGenericWords(['Übersicht']);

                return $event;
            }
        }, $this->get(FileNameTransliteratorInterface::class));

        $this->assertSame(FileNameConventionPattern::GENERIC, $analyzer->analyze('Übersicht.jpg'));
        $this->assertSame(FileNameConventionPattern::GENERIC, $analyzer->analyze('uebersicht.jpg'));
        $this->assertSame(FileNameConventionPattern::GENERIC, $analyzer->analyze('uebersicht_2.jpg'));
        $this->assertNull($analyzer->analyze('uebersicht-der-ergebnisse.jpg'));
    }
}
