<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\ImageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckInterface;
use FGTCLB\A11yByDefault\ImageCheck\CheckRegistry;
use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\Subject\CheckSubjectInterface;
use FGTCLB\A11yByDefault\ImageCheck\SubjectChecker;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class SubjectCheckerTest extends TestCase
{
    private function check(string $identifier, CheckScope $scope, CheckSeverity|\Throwable $outcome): CheckInterface
    {
        return new class ($identifier, $scope, $outcome) implements CheckInterface {
            public function __construct(
                private readonly string $identifier,
                private readonly CheckScope $scope,
                private readonly CheckSeverity|\Throwable $outcome,
            ) {}

            public function getIdentifier(): string
            {
                return $this->identifier;
            }

            public function getScope(): CheckScope
            {
                return $this->scope;
            }

            public function isEnabled(): bool
            {
                return true;
            }

            public function check(CheckSubjectInterface $subject): CheckResult
            {
                if ($this->outcome instanceof \Throwable) {
                    throw $this->outcome;
                }

                return new CheckResult($this->identifier, 1, 1, $this->scope, $this->outcome, 'm');
            }
        };
    }

    private function subject(): CheckSubjectInterface
    {
        $subject = $this->createMock(CheckSubjectInterface::class);
        $subject->method('getFileUid')->willReturn(1);

        return $subject;
    }

    #[Test]
    public function returnsOnlyNonOkResultsOfTheRequestedScope(): void
    {
        $checker = new SubjectChecker(new CheckRegistry([
            $this->check('reference-warning', CheckScope::REFERENCE, CheckSeverity::WARNING),
            $this->check('reference-ok', CheckScope::REFERENCE, CheckSeverity::OK),
            $this->check('file-error', CheckScope::FILE, CheckSeverity::ERROR),
        ]), new NullLogger());
        $incomplete = false;

        $results = $checker->run(CheckScope::REFERENCE, $this->subject(), $incomplete);

        $this->assertCount(1, $results);
        $this->assertSame('reference-warning', $results[0]->checkIdentifier);
        $this->assertFalse($incomplete);
    }

    #[Test]
    public function marksIncompleteAndKeepsOtherResultsWhenACheckThrows(): void
    {
        $checker = new SubjectChecker(new CheckRegistry([
            $this->check('broken', CheckScope::REFERENCE, new \RuntimeException('boom', 1797253801)),
            $this->check('reference-warning', CheckScope::REFERENCE, CheckSeverity::WARNING),
        ]), new NullLogger());
        $incomplete = false;

        $results = $checker->run(CheckScope::REFERENCE, $this->subject(), $incomplete);

        $this->assertCount(1, $results);
        $this->assertSame('reference-warning', $results[0]->checkIdentifier);
        $this->assertTrue($incomplete);
    }
}
