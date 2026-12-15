<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Frontend;

use Composer\InstalledVersions;
use FGTCLB\A11yByDefault\Backend\ScanPreviewUri;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The content elements of a PAGEVIEW page, fetched by the "page-content" data processor, carry the markers of the
 * scan as well: they are rendered through "tt_content" too.
 */
final class ContentElementMarkersPageViewTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'fluid_styled_content',
    ];

    protected array $testExtensionsToLoad = [
        'a11y_by_default',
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
YAML, true);
        $this->setUpBackendUser(1);
    }

    #[Test]
    public function contentElementsRenderedByTheirRecordInTheTemplateCarryTheMarkers(): void
    {
        $this->useTypoScript('ContentElementMarkersPageView');
        $scanUri = $this->get(ScanPreviewUri::class)->forPage(1, 0);

        $body = (string)$this->executeFrontendSubRequest(
            new InternalRequest($scanUri),
            (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(0),
        )->getBody();

        $this->assertMatchesRegularExpression('#<!--a11y-ce:1-->.*Body of the first element.*<!--/a11y-ce:1-->#s', $body);
        $this->assertMatchesRegularExpression(
            '#<!--a11y-ce:2-->.*<!--a11y-ce:3-->.*Body of the referenced element.*<!--/a11y-ce:3-->.*<!--/a11y-ce:2-->#s',
            $body,
        );
    }

    #[Test]
    public function contentElementsOfAContentAreaCarryTheMarkers(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 14) {
            $this->markTestSkipped('f:render.contentArea exists from TYPO3 14 on.');
        }
        $this->useTypoScript('ContentElementMarkersContentArea');
        $scanUri = $this->get(ScanPreviewUri::class)->forPage(1, 0);

        $body = (string)$this->executeFrontendSubRequest(
            new InternalRequest($scanUri),
            (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(0),
        )->getBody();

        $this->assertMatchesRegularExpression('#<!--a11y-ce:1-->.*Body of the first element.*<!--/a11y-ce:1-->#s', $body);
        $this->assertMatchesRegularExpression(
            '#<!--a11y-ce:2-->.*<!--a11y-ce:3-->.*Body of the referenced element.*<!--/a11y-ce:3-->.*<!--/a11y-ce:2-->#s',
            $body,
        );
    }

    #[Test]
    public function visitorOfAPageViewPageGetsNoMarkers(): void
    {
        $this->useTypoScript('ContentElementMarkersPageView');

        $body = (string)$this->executeFrontendSubRequest(new InternalRequest('http://localhost/'))->getBody();

        $this->assertStringContainsString('Body of the first element', $body);
        $this->assertStringNotContainsString('a11y-ce', $body);
    }

    private function useTypoScript(string $fileName): void
    {
        $this->setUpFrontendRootPage(
            1,
            [
                'setup' => [
                    'EXT:a11y_by_default/Tests/Functional/Fixtures/TypoScript/' . $fileName . '.typoscript',
                ],
            ],
        );
        // setUpFrontendRootPage() writes a template that clears the TypoScript before it, which would drop the
        // TypoScript of fluid_styled_content.
        $this->getConnectionPool()->getConnectionForTable('sys_template')->update('sys_template', ['clear' => 0], ['pid' => 1]);
    }
}
