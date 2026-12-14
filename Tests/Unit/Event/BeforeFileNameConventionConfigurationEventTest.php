<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\Event;

use FGTCLB\A11yByDefault\Event\BeforeFileNameConventionConfigurationEvent;
use FGTCLB\A11yByDefault\FileName\FileNameConventionPattern;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BeforeFileNameConventionConfigurationEventTest extends TestCase
{
    #[Test]
    public function addsWordsNormalizedAndDeduplicated(): void
    {
        $event = new BeforeFileNameConventionConfigurationEvent(['bild']);

        $event->addGenericWords([' Teaser ', 'bild', '', 'TEASER']);

        $this->assertSame(['bild', 'teaser'], $event->getGenericWords());
    }

    #[Test]
    public function replacesTheWords(): void
    {
        $event = new BeforeFileNameConventionConfigurationEvent(['bild']);

        $event->setGenericWords(['Foto']);

        $this->assertSame(['foto'], $event->getGenericWords());
    }

    #[Test]
    public function collectsExpressionsWithoutDuplicates(): void
    {
        $event = new BeforeFileNameConventionConfigurationEvent([]);

        $event->addGenericExpression('/^a/');
        $event->addGenericExpression('/^a/');

        $this->assertSame(['/^a/'], $event->getGenericExpressions());
        $event->setGenericExpressions(['/^b/']);
        $this->assertSame(['/^b/'], $event->getGenericExpressions());
    }

    #[Test]
    public function disablesAndEnablesAPattern(): void
    {
        $event = new BeforeFileNameConventionConfigurationEvent([]);

        $event->disablePattern(FileNameConventionPattern::HASH);
        $event->disablePattern(FileNameConventionPattern::HASH);
        $this->assertSame([FileNameConventionPattern::HASH], $event->getDisabledPatterns());

        $event->enablePattern(FileNameConventionPattern::HASH);
        $this->assertSame([], $event->getDisabledPatterns());
    }
}
