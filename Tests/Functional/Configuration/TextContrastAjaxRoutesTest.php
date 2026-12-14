<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Configuration;

use FGTCLB\A11yByDefault\Controller\TextContrastController;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class TextContrastAjaxRoutesTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'a11y_by_default',
    ];

    /**
     * @return array<string, array<string, mixed>>
     */
    private function routes(): array
    {
        return require __DIR__ . '/../../../Configuration/Backend/AjaxRoutes.php';
    }

    #[Test]
    public function analyzeIsPostOnlyBecauseEachCallBillsTheVisionApi(): void
    {
        $route = $this->routes()['a11y_by_default_text_contrast_analyze'];

        $this->assertSame(['POST'], $route['methods']);
        $this->assertSame('/a11y-by-default/text-contrast/analyze', $route['path']);
        $this->assertSame(TextContrastController::class . '::analyzeAction', $route['target']);
    }

    #[Test]
    public function showIsReadOnlyGet(): void
    {
        $route = $this->routes()['a11y_by_default_text_contrast_show'];

        $this->assertSame(['GET'], $route['methods']);
        $this->assertSame('/a11y-by-default/text-contrast/show', $route['path']);
        $this->assertSame(TextContrastController::class . '::showAction', $route['target']);
    }
}
