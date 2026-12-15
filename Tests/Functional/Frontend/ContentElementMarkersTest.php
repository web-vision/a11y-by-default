<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Frontend;

use Composer\InstalledVersions;
use FGTCLB\A11yByDefault\Backend\ScanPreviewUri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The markers around the content elements exist for the scan of the backend user alone: real frontend requests prove
 * that nobody else gets them, that no cache keeps them and that the page module scan gets them.
 *
 * The backend user works in the live workspace: without a workspace the testing framework puts the user in an
 * offline one, where the core disables every cache for the preview by itself.
 */
final class ContentElementMarkersTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'fluid_styled_content',
    ];

    protected array $testExtensionsToLoad = [
        'a11y_by_default',
    ];

    /**
     * The testing framework switches these caches off; the tests are about what ends up in them.
     */
    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'caching' => [
                'cacheConfigurations' => [
                    'pages' => [
                        'backend' => Typo3DatabaseBackend::class,
                    ],
                    'hash' => [
                        'backend' => Typo3DatabaseBackend::class,
                    ],
                ],
            ],
        ],
    ];

    public static function setUpBeforeClass(): void
    {
        if (!InstalledVersions::isInstalled('typo3/cms-fluid-styled-content')) {
            self::markTestSkipped('typo3/cms-fluid-styled-content is not installed.');
        }

        parent::setUpBeforeClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Frontend/ContentElementMarkers.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/developer_corner_be_users.csv');
        $this->setUpFrontendRootPage(
            1,
            [
                'setup' => [
                    'EXT:a11y_by_default/Tests/Functional/Fixtures/TypoScript/ContentElementMarkers.typoscript',
                ],
            ],
        );
        // setUpFrontendRootPage() writes a template that clears the TypoScript before it, which would drop the
        // TypoScript of fluid_styled_content.
        $this->getConnectionPool()->getConnectionForTable('sys_template')->update('sys_template', ['clear' => 0], ['pid' => 1]);
        $path = Environment::getConfigPath() . '/sites/testing/config.yaml';
        GeneralUtility::mkdir_deep(dirname($path));
        GeneralUtility::writeFile($path, <<<YAML
rootPageId: 1
base: 'http://localhost/'
dependencies:
  - typo3/fluid-styled-content
languages:
  -
    title: English
    enabled: true
    languageId: 0
    base: /
    locale: en_US.UTF-8
  -
    title: German
    enabled: true
    languageId: 1
    base: /de/
    locale: de_DE.UTF-8
    fallbackType: strict
YAML, true);
        $this->setUpBackendUser(1);
    }

    #[Test]
    public function scanAddressMarksEveryContentElementForTheBackendUserOfTheScan(): void
    {
        $scanUri = $this->get(ScanPreviewUri::class)->forPage(1, 0);

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($scanUri),
            (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(0),
        );

        $body = (string)$response->getBody();
        $this->assertMatchesRegularExpression('#<!--a11y-ce:1-->.*Body of the first element.*<!--/a11y-ce:1-->#s', $body);
        // The shortcut renders an element of another page inside its own markers.
        $this->assertMatchesRegularExpression(
            '#<!--a11y-ce:2-->.*<!--a11y-ce:3-->.*Body of the referenced element.*<!--/a11y-ce:3-->.*<!--/a11y-ce:2-->#s',
            $body,
        );
        $this->assertMatchesRegularExpression('#<!--/a11y-ce:1-->.*<!--a11y-ce:2-->#s', $body);
        $this->assertStringContainsString('no-store', $response->getHeaderLine('Cache-Control'));
    }

    #[Test]
    public function scanIsKeptFromProxiesEvenWhenTheSiteLetsThemCacheItsPages(): void
    {
        $scanUri = $this->get(ScanPreviewUri::class)->forPage(1, 0);

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($scanUri),
            (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(0),
        );

        $this->assertStringContainsString('<!--a11y-ce:1-->', (string)$response->getBody());
        $this->assertStringContainsString('no-store', $response->getHeaderLine('Cache-Control'));
        $this->assertStringNotContainsString('public', $response->getHeaderLine('Cache-Control'));
    }

    #[Test]
    public function signatureOfTheScanMarksOnlyThePageItWasMadeFor(): void
    {
        $scanUriOfTheSecondPage = $this->get(ScanPreviewUri::class)->forPage(4, 0);
        parse_str((string)parse_url($this->get(ScanPreviewUri::class)->forPage(1, 0), PHP_URL_QUERY), $parametersOfTheFirstPage);
        $signatureOfTheFirstPage = $parametersOfTheFirstPage['tx_a11ybydefault_scan'];
        $this->assertIsString($signatureOfTheFirstPage);
        $context = (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(0);

        $ownBody = (string)$this->executeFrontendSubRequest(new InternalRequest($scanUriOfTheSecondPage), $context)->getBody();
        $foreignBody = (string)$this->executeFrontendSubRequest(
            new InternalRequest((string)preg_replace(
                '/tx_a11ybydefault_scan=[^&]+/',
                'tx_a11ybydefault_scan=' . $signatureOfTheFirstPage,
                $scanUriOfTheSecondPage,
            )),
            $context,
        )->getBody();

        // The control: the scan address of the second page marks its content element.
        $this->assertStringContainsString('<!--a11y-ce:5-->', $ownBody);
        $this->assertStringContainsString('Body of the second page', $foreignBody);
        $this->assertStringNotContainsString('a11y-ce', $foreignBody);
    }

    #[Test]
    public function scanAddressOfATranslationMarksTheTranslatedContentElements(): void
    {
        $scanUri = $this->get(ScanPreviewUri::class)->forPage(1, 1);

        $body = (string)$this->executeFrontendSubRequest(
            new InternalRequest($scanUri),
            (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(0),
        )->getBody();

        $this->assertMatchesRegularExpression('#<!--a11y-ce:10-->.*Inhalt des ersten Elements.*<!--/a11y-ce:10-->#s', $body);
        $this->assertStringNotContainsString('<!--a11y-ce:1-->', $body);
    }

    /**
     * @param array<string, mixed>|null $parameters the query parameters, null for those of the scan address
     */
    #[Test]
    #[DataProvider('requestsWithoutMarkers')]
    public function requestWithoutTheSignatureOfItsBackendUserHasNoMarkers(?int $backendUserId, ?array $parameters): void
    {
        $scanUri = $this->get(ScanPreviewUri::class)->forPage(1, 0);
        $request = $parameters === null
            ? new InternalRequest($scanUri)
            : (new InternalRequest('http://localhost/'))->withQueryParameters($parameters);
        $context = new InternalRequestContext();
        if ($backendUserId !== null) {
            $context = $context->withBackendUserId($backendUserId)->withWorkspaceId(0);
        }

        $body = (string)$this->executeFrontendSubRequest($request, $context)->getBody();

        $this->assertStringContainsString('Body of the first element', $body);
        $this->assertStringNotContainsString('a11y-ce', $body);
    }

    public static function requestsWithoutMarkers(): \Generator
    {
        yield 'visitor with the scan address of a backend user' => [
            'backendUserId' => null,
            'parameters' => null,
        ];
        yield 'visitor with a made-up signature' => [
            'backendUserId' => null,
            'parameters' => ['tx_a11ybydefault_scan' => 'da39a3ee5e6b4b0d3255bfef95601890afd80709'],
        ];
        yield 'backend user browsing the frontend' => [
            'backendUserId' => 1,
            'parameters' => [],
        ];
        yield 'backend user with a made-up signature' => [
            'backendUserId' => 1,
            'parameters' => ['tx_a11ybydefault_scan' => 'da39a3ee5e6b4b0d3255bfef95601890afd80709'],
        ];
        yield 'backend user with an empty signature' => [
            'backendUserId' => 1,
            'parameters' => ['tx_a11ybydefault_scan' => ''],
        ];
        yield 'other backend user with the scan address of the first' => [
            'backendUserId' => 2,
            'parameters' => null,
        ];
    }

    #[Test]
    public function scanWritesNothingToThePageCache(): void
    {
        $scanUri = $this->get(ScanPreviewUri::class)->forPage(1, 0);

        $this->executeFrontendSubRequest(new InternalRequest($scanUri), (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(0));

        $this->assertSame(0, $this->getConnectionPool()->getConnectionForTable('cache_pages')->count('*', 'cache_pages', []));
        $body = (string)$this->executeFrontendSubRequest(new InternalRequest('http://localhost/'))->getBody();
        $this->assertStringContainsString('Body of the first element', $body);
        $this->assertStringNotContainsString('a11y-ce', $body);
        // The control: the page cache is in use.
        $this->assertSame(1, $this->getConnectionPool()->getConnectionForTable('cache_pages')->count('*', 'cache_pages', []));
    }

    #[Test]
    public function scanIsNotServedFromThePageCacheAndLeavesItClean(): void
    {
        $scanUri = $this->get(ScanPreviewUri::class)->forPage(1, 0);
        $this->executeFrontendSubRequest(new InternalRequest('http://localhost/'));
        $cachedPages = $this->getConnectionPool()->getConnectionForTable('cache_pages')
            ->select(['*'], 'cache_pages')->fetchAllAssociative();
        $this->assertCount(1, $cachedPages);

        $scanBody = (string)$this->executeFrontendSubRequest(
            new InternalRequest($scanUri),
            (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(0),
        )->getBody();
        $visitorBody = (string)$this->executeFrontendSubRequest(new InternalRequest('http://localhost/'))->getBody();

        $this->assertStringContainsString('<!--a11y-ce:1-->', $scanBody);
        $this->assertStringNotContainsString('a11y-ce', $visitorBody);
        $this->assertSame(
            $cachedPages,
            $this->getConnectionPool()->getConnectionForTable('cache_pages')->select(['*'], 'cache_pages')->fetchAllAssociative(),
        );
    }

    /**
     * Content cached through "stdWrap.cache" is stored while the page is rendered, even when the page itself is
     * not cached.
     */
    #[Test]
    public function contentCachedOnItsOwnNeverKeepsMarkers(): void
    {
        $scanUri = $this->get(ScanPreviewUri::class)->forPage(1, 0);

        $this->executeFrontendSubRequest(new InternalRequest($scanUri), (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(0));
        $visitorBody = (string)$this->executeFrontendSubRequest(new InternalRequest('http://localhost/'))->getBody();

        $this->assertStringContainsString('Body of the cached element', $visitorBody);
        $this->assertStringNotContainsString('a11y-ce', $visitorBody);
        $cachedContent = $this->getConnectionPool()->getConnectionForTable('cache_hash')
            ->select(['content'], 'cache_hash')->fetchFirstColumn();
        $this->assertNotSame([], $cachedContent);
        foreach ($cachedContent as $content) {
            $this->assertStringNotContainsString('a11y-ce', (string)$content);
        }
    }
}
