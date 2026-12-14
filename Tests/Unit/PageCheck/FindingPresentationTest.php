<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\PageCheck;

use FGTCLB\A11yByDefault\Exception\InvalidFindingSeverityException;
use FGTCLB\A11yByDefault\PageCheck\FindingPresentation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FindingPresentationTest extends UnitTestCase
{
    #[Test]
    #[DataProvider('impactProvider')]
    public function mapsAnImpactToLabelIconAndBadge(string $impact, string $icon, string $badge): void
    {
        $presentation = FindingPresentation::forImpact($impact);

        $this->assertSame($impact, $presentation['impact']);
        $this->assertSame('module.filters.severity.' . $impact, $presentation['labelKey']);
        $this->assertSame($icon, $presentation['icon']);
        $this->assertSame($badge, $presentation['badge']);
    }

    public static function impactProvider(): \Generator
    {
        yield 'critical' => ['impact' => 'critical', 'icon' => 'status-dialog-error', 'badge' => 'text-bg-danger'];
        yield 'serious' => ['impact' => 'serious', 'icon' => 'status-dialog-warning', 'badge' => 'a11y-severity-serious'];
        yield 'moderate' => ['impact' => 'moderate', 'icon' => 'status-dialog-information', 'badge' => 'text-bg-warning'];
        yield 'minor' => ['impact' => 'minor', 'icon' => 'status-dialog-notification', 'badge' => 'text-bg-secondary'];
    }

    #[Test]
    #[DataProvider('checkSeverityProvider')]
    public function mapsACheckSeverityToAnImpact(string $severity, string $impact): void
    {
        $this->assertSame($impact, FindingPresentation::forCheckSeverity($severity)['impact']);
    }

    public static function checkSeverityProvider(): \Generator
    {
        yield 'error' => ['severity' => 'error', 'impact' => 'serious'];
        yield 'warning' => ['severity' => 'warning', 'impact' => 'moderate'];
        yield 'info' => ['severity' => 'info', 'impact' => 'minor'];
    }

    #[Test]
    public function listsTheImpactsWorstFirst(): void
    {
        $this->assertSame(['critical', 'serious', 'moderate', 'minor'], FindingPresentation::impacts());
    }

    #[Test]
    public function theCalloutDoesNotDependOnTheWorstFinding(): void
    {
        $this->assertSame('warning', FindingPresentation::callout(true));
        $this->assertSame('success', FindingPresentation::callout(false));
    }

    #[Test]
    public function rejectsAnUnknownImpact(): void
    {
        $this->expectException(InvalidFindingSeverityException::class);
        $this->expectExceptionCode(1797251708);

        FindingPresentation::forImpact('blocker');
    }

    #[Test]
    public function rejectsAnUnknownCheckSeverity(): void
    {
        $this->expectException(InvalidFindingSeverityException::class);
        $this->expectExceptionCode(1797251713);

        FindingPresentation::forCheckSeverity('ok');
    }
}
