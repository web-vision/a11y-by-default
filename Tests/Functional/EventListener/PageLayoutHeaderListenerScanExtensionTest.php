<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\EventListener;

use FGTCLB\A11yByDefault\EventListener\PageLayoutHeaderListener;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Context\PageContextFactory;
use TYPO3\CMS\Backend\Controller\Event\ModifyPageLayoutContentEvent;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageLayoutHeaderListenerScanExtensionTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'a11y_by_default',
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Extensions/test_scan_extension',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/developer_corner_be_users.csv');
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
        $this->get(Router::class)->addRoute(
            'web_a11y_by_default',
            new Route('/module/web/a11y-by-default', [
                '_identifier' => 'web_a11y_by_default',
                'packageName' => 'fgtclb/a11y-by-default',
            ])
        );
    }

    #[Test]
    public function headerContainsTheScanExtensionsOfListeners(): void
    {
        $content = $this->renderHeader();

        $providers = $this->decodeAttribute($content, 'data-issue-providers');
        $this->assertSame('/test-issues', $providers['test'] ?? null);
        $this->assertArrayHasKey('image-check', $providers);
        // The rule the test extension replaces stays with it; the image data checks replace the others.
        $this->assertEquals([
            'a11y-redundant-img-title' => 'image-check',
            'a11y-img-alt-too-short' => 'image-check',
            'a11y-img-alt-redundant-prefix' => 'image-check',
            'a11y-img-alt-filename' => 'test',
        ], $this->decodeAttribute($content, 'data-replaced-rules'));
        $rules = $this->decodeAttribute($content, 'data-classification-rules');
        $this->assertSame(
            ['responsibility' => 'editor', 'hint' => 'Fix the test content.'],
            $rules['test/rule'] ?? null,
        );
        $this->assertArrayHasKey('image-alt', $rules);
    }

    #[Test]
    public function headerTranslatesTheHintsOfTheClassificationRules(): void
    {
        $content = $this->renderHeader();
        $rules = $this->decodeAttribute($content, 'data-classification-rules');

        $this->assertSame('editor', $rules['test/label-rule']['responsibility'] ?? null);
        $this->assertNotSame('', $rules['test/label-rule']['hint'] ?? '');
        $this->assertStringNotContainsString('LLL:', $rules['test/label-rule']['hint'] ?? '');
        foreach ($rules as $ruleId => $rule) {
            $this->assertStringNotContainsString('LLL:', $rule['hint'], $ruleId);
            $this->assertStringNotContainsString('LLL:', $rule['developerHint'] ?? '', $ruleId);
        }
    }

    private function renderHeader(): string
    {
        $queryParams = ['id' => 1];
        $route = new Route('/module/web/a11y-by-default', [
            '_identifier' => 'web_a11y_by_default',
            'packageName' => 'fgtclb/a11y-by-default',
        ]);
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams($queryParams)
            ->withAttribute('route', $route)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $request = $request->withAttribute('site', new Site('test', 1, ['base' => 'https://example.com/']));
        $moduleTemplate = $this->get(ModuleTemplateFactory::class)->create($request);

        // TYPO3 14.3 requires a PageContext as third constructor argument, 13.4 accepts two arguments only.
        $eventReflection = new \ReflectionClass(ModifyPageLayoutContentEvent::class);
        $arguments = [$request, $moduleTemplate];
        if ($eventReflection->getConstructor()?->getNumberOfParameters() === 3 && class_exists(PageContextFactory::class)) {
            $arguments[] = $this->get(PageContextFactory::class)->createFromRequest(
                $request,
                1,
                $GLOBALS['BE_USER'],
            );
        }
        $event = $eventReflection->newInstanceArgs($arguments);

        $this->get(PageLayoutHeaderListener::class)($event);

        return $event->getHeaderContent();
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
