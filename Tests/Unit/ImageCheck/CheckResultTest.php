<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\ImageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CheckResultTest extends TestCase
{
    #[Test]
    public function constructorAssignsAllPropertiesReadOnly(): void
    {
        $result = new CheckResult(
            'missing-alt-text',
            42,
            7,
            CheckScope::REFERENCE,
            CheckSeverity::ERROR,
            'Alt text is missing.',
            ['field' => 'alternative'],
        );

        $this->assertSame('missing-alt-text', $result->checkIdentifier);
        $this->assertSame(42, $result->fileUid);
        $this->assertSame(7, $result->fileReferenceUid);
        $this->assertSame(CheckScope::REFERENCE, $result->scope);
        $this->assertSame(CheckSeverity::ERROR, $result->severity);
        $this->assertSame('Alt text is missing.', $result->message);
        $this->assertSame(['field' => 'alternative'], $result->details);
    }

    #[Test]
    public function fileReferenceUidAndDetailsDefaultToNull(): void
    {
        $result = new CheckResult(
            'file-name-convention',
            42,
            null,
            CheckScope::FILE,
            CheckSeverity::WARNING,
            'File name contains spaces.',
        );

        $this->assertNull($result->fileReferenceUid);
        $this->assertNull($result->details);
    }
}
