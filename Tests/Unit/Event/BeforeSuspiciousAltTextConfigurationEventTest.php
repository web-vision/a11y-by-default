<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\Event;

use FGTCLB\A11yByDefault\Event\BeforeSuspiciousAltTextConfigurationEvent;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BeforeSuspiciousAltTextConfigurationEventTest extends TestCase
{
    #[Test]
    public function exposesTheInitialLists(): void
    {
        $event = new BeforeSuspiciousAltTextConfigurationEvent(
            ['default' => ['bild']],
            ['default' => ['bild von']],
        );

        $this->assertSame(['default' => ['bild']], $event->getGenericWords());
        $this->assertSame(['default' => ['bild von']], $event->getRedundantPrefixes());
    }

    #[Test]
    public function addsANewLanguageNormalizedAndDeduplicated(): void
    {
        $event = new BeforeSuspiciousAltTextConfigurationEvent(['default' => ['bild']], ['default' => []]);

        $event->addGenericWords('fr', [' Image ', 'image', '', 'Photo']);
        $event->addRedundantPrefixes('fr', ['Image de ']);

        $this->assertSame(['image', 'photo'], $event->getGenericWords()['fr']);
        $this->assertSame(['image de'], $event->getRedundantPrefixes()['fr']);
    }

    #[Test]
    public function extendsAnExistingLanguage(): void
    {
        $event = new BeforeSuspiciousAltTextConfigurationEvent(['de' => ['bild']], ['de' => ['bild von']]);

        $event->addGenericWords('de', ['Bild', 'Abbild']);

        $this->assertSame(['bild', 'abbild'], $event->getGenericWords()['de']);
    }
}
