<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\NoGd;

use FGTCLB\A11yByDefault\Controller\A11yController;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Runs only in PHP without the extension GD ("runTests.sh -s functionalNoGd"), the
 * regular functional suites exclude the group. Features that need GD switch
 * themselves off, so the extension has to build its DI container and load the
 * backend without it.
 */
#[Group('no-gd')]
final class WithoutGdExtensionTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
        $this->get(Router::class)->addRoute('web_a11y_by_default', $this->createRoute());
    }

    #[Test]
    public function phpRunsWithoutTheGdExtension(): void
    {
        $this->assertFalse(extension_loaded('gd'), 'This test must run with GD unloaded, use "runTests.sh -s functionalNoGd".');
        $this->assertFalse(function_exists('imagecreatetruecolor'));
    }

    #[Test]
    public function theContainerBuildsAndTheBackendModuleRenders(): void
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['id' => 1])
            ->withAttribute('route', $this->createRoute())
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));

        $response = $this->get(A11yController::class)->index($request);

        $this->assertSame(200, $response->getStatusCode());
    }

    private function createRoute(): Route
    {
        return new Route('/module/web/a11y-by-default', [
            '_identifier' => 'web_a11y_by_default',
            'packageName' => 'fgtclb/a11y-by-default',
        ]);
    }
}
