<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional;

use FGTCLB\A11yByDefault\Controller\A11yController;
use FGTCLB\A11yByDefault\EventListener\PageLayoutHeaderListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Page\ImportMapFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The specifiers are the constants the PHP code hands to loadJavaScriptModule(). A mismatch with
 * Configuration/JavaScriptModules.php only shows up in the browser, so resolve them through the core's import map.
 */
final class JavaScriptModulesImportMapTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    #[Test]
    #[DataProvider('moduleSpecifierProvider')]
    public function importMapResolvesModuleToExistingFile(string $specifier): void
    {
        $subject = $this->get(ImportMapFactory::class)->create(false);

        $resolved = $subject->resolveImport($specifier, false);

        $this->assertNotNull($resolved, $specifier . ' is not resolved by the import map');
        $path = (string)parse_url($resolved, PHP_URL_PATH);
        $this->assertStringContainsString('a11y_by_default/Resources/Public/JavaScript/', $path);
        $this->assertFileExists(Environment::getPublicPath() . '/' . ltrim($path, '/'));
    }

    public static function moduleSpecifierProvider(): \Generator
    {
        yield 'backend module' => [
            'specifier' => A11yController::JAVASCRIPT_MODULE,
        ];
        yield 'page layout summary' => [
            'specifier' => PageLayoutHeaderListener::JAVASCRIPT_MODULE,
        ];
    }
}
