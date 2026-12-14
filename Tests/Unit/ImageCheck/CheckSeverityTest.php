<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\ImageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CheckSeverityTest extends TestCase
{
    #[Test]
    public function casesHaveExpectedStringValues(): void
    {
        $this->assertSame('ok', CheckSeverity::OK->value);
        $this->assertSame('info', CheckSeverity::INFO->value);
        $this->assertSame('warning', CheckSeverity::WARNING->value);
        $this->assertSame('error', CheckSeverity::ERROR->value);
    }

    #[Test]
    public function weightOrdersSeverities(): void
    {
        $this->assertSame(
            [0, 1, 2, 3],
            array_map(
                static fn(CheckSeverity $severity): int => $severity->weight(),
                [CheckSeverity::OK, CheckSeverity::INFO, CheckSeverity::WARNING, CheckSeverity::ERROR],
            ),
        );
    }
}
