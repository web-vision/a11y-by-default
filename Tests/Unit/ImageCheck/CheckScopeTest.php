<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\ImageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CheckScopeTest extends TestCase
{
    #[Test]
    public function casesHaveExpectedStringValues(): void
    {
        $this->assertSame('reference', CheckScope::REFERENCE->value);
        $this->assertSame('file', CheckScope::FILE->value);
    }
}
