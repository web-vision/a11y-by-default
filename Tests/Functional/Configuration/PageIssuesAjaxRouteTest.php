<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Configuration;

use FGTCLB\A11yByDefault\Controller\PageIssuesController;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageIssuesAjaxRouteTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    #[Test]
    public function theRouteIsAReadOnlyGetRouteOfThePageIssuesController(): void
    {
        $routes = require dirname(__DIR__, 3) . '/Configuration/Backend/AjaxRoutes.php';

        $this->assertSame('/a11y-by-default/page-issues', $routes['a11y_by_default_page_issues']['path']);
        $this->assertSame(['GET'], $routes['a11y_by_default_page_issues']['methods']);
        $this->assertSame(PageIssuesController::class . '::issuesAction', $routes['a11y_by_default_page_issues']['target']);
    }

    #[Test]
    public function theRouteTargetIsReachableThroughTheContainer(): void
    {
        $this->assertTrue($this->getContainer()->has(PageIssuesController::class));
    }
}
