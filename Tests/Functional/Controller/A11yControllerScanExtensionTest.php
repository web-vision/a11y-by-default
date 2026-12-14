<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Controller;

use FGTCLB\A11yByDefault\Controller\A11yController;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class A11yControllerScanExtensionTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'a11y_by_default',
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Extensions/test_scan_extension',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');

        $route = new Route('/module/web/a11y-by-default', [
            '_identifier' => 'web_a11y_by_default',
            'packageName' => 'fgtclb/a11y-by-default',
        ]);
        $this->get(Router::class)->addRoute('web_a11y_by_default', $route);
    }

    #[Test]
    public function moduleContainsTheScanExtensionsOfListeners(): void
    {
        $body = $this->renderModule();

        $providers = $this->decodeAttribute($body, 'data-issue-providers');
        $this->assertSame('/test-issues', $providers['test'] ?? null);
        $this->assertArrayHasKey('image-check', $providers);
        // The rule the test extension replaces stays with it; the image data checks replace the others.
        $this->assertEquals([
            'a11y-redundant-img-title' => 'image-check',
            'a11y-img-alt-too-short' => 'image-check',
            'a11y-img-alt-redundant-prefix' => 'image-check',
            'a11y-img-alt-filename' => 'test',
        ], $this->decodeAttribute($body, 'data-replaced-rules'));
    }

    #[Test]
    public function moduleResolvesTheHintOfRulesFromListeners(): void
    {
        $body = $this->renderModule();

        $this->assertStringContainsString(
            '"test\/rule":{"responsibility":"editor","hint":"Fix the test content."}',
            $body,
        );
        $this->assertStringContainsString('"image-alt":', $body);
    }

    #[Test]
    public function moduleResolvesLabelReferencesInTheHintOfRulesFromListeners(): void
    {
        $body = $this->renderModule();

        $this->assertStringContainsString(
            '"test\/label-rule":{"responsibility":"editor","hint":"Add alt text to the image map area in the content editor."}',
            $body,
        );
        $this->assertStringNotContainsString('LLL:EXT:a11y_by_default', $body);
    }

    private function renderModule(): string
    {
        $route = new Route('/module/web/a11y-by-default', [
            '_identifier' => 'web_a11y_by_default',
            'packageName' => 'fgtclb/a11y-by-default',
        ]);
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['id' => 1])
            ->withAttribute('route', $route)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));

        return (string)$this->get(A11yController::class)->index($request)->getBody();
    }

    /**
     * @return array<array-key, mixed>
     */
    private function decodeAttribute(string $html, string $name): array
    {
        if (preg_match('#' . preg_quote($name, '#') . '="([^"]*)"#', $html, $matches) !== 1) {
            $this->fail(sprintf('Attribute "%s" is missing.', $name));
        }

        return json_decode(html_entity_decode($matches[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
    }
}
