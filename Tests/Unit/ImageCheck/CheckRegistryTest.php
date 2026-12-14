<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\ImageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckInterface;
use FGTCLB\A11yByDefault\ImageCheck\CheckRegistry;
use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\Subject\CheckSubjectInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CheckRegistryTest extends TestCase
{
    #[Test]
    public function getChecksForScopeReturnsOnlyMatchingChecks(): void
    {
        $referenceCheck = $this->makeCheck('missing-alt-text', CheckScope::REFERENCE);
        $fileCheck = $this->makeCheck('file-name-convention', CheckScope::FILE);

        $registry = new CheckRegistry([$referenceCheck, $fileCheck]);

        $this->assertSame([$referenceCheck], $registry->getChecksForScope(CheckScope::REFERENCE));
        $this->assertSame([$fileCheck], $registry->getChecksForScope(CheckScope::FILE));
    }

    #[Test]
    public function getChecksForScopeReturnsEmptyArrayWhenNoneMatch(): void
    {
        $registry = new CheckRegistry([$this->makeCheck('file-name-convention', CheckScope::FILE)]);

        $this->assertSame([], $registry->getChecksForScope(CheckScope::REFERENCE));
    }

    #[Test]
    public function aDisabledCheckIsNotHandedOut(): void
    {
        $enabled = $this->makeCheck('missing-alt-text', CheckScope::REFERENCE);
        $disabled = $this->makeCheck('file-name-convention', CheckScope::REFERENCE, false);

        $registry = new CheckRegistry([$disabled, $enabled]);

        $this->assertSame([$enabled], $registry->getChecksForScope(CheckScope::REFERENCE));
    }

    private function makeCheck(string $identifier, CheckScope $scope, bool $enabled = true): CheckInterface
    {
        return new class ($identifier, $scope, $enabled) implements CheckInterface {
            public function __construct(
                private readonly string $identifier,
                private readonly CheckScope $scope,
                private readonly bool $enabled,
            ) {}

            public function isEnabled(): bool
            {
                return $this->enabled;
            }

            public function getIdentifier(): string
            {
                return $this->identifier;
            }

            public function getScope(): CheckScope
            {
                return $this->scope;
            }

            public function check(CheckSubjectInterface $subject): CheckResult
            {
                return new CheckResult($this->identifier, $subject->getFileUid(), $subject->getFileReferenceUid(), $this->scope, CheckSeverity::OK, 'ok');
            }
        };
    }
}
