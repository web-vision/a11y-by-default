<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\FormEngine;

use FGTCLB\A11yByDefault\FormEngine\FormDataValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FormDataValueTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, int}>
     */
    public static function values(): iterable
    {
        yield 'group item' => [[['uid' => 5]], 5];
        yield 'select list' => [[3], 3];
        yield 'numeric string' => ['4', 4];
        yield 'null' => [null, 0];
        yield 'non-numeric' => ['NEW12', 0];
    }

    #[Test]
    #[DataProvider('values')]
    public function firstSelectedUid(mixed $value, int $expected): void
    {
        $this->assertSame($expected, FormDataValue::firstSelectedUid($value));
    }
}
