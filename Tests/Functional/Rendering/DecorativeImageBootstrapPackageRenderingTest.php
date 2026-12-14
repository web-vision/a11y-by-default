<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Rendering;

use Composer\InstalledVersions;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Renders the image partial of the Bootstrap Package site set in a real frontend request.
 */
final class DecorativeImageBootstrapPackageRenderingTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'fluid_styled_content',
    ];

    protected array $testExtensionsToLoad = [
        'bk2k/bootstrap-package',
        'a11y_by_default',
    ];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Images/dummy.jpg' => 'fileadmin/dummy.jpg',
    ];

    protected array $configurationToUseInTestInstance = [
        'GFX' => [
            'processor_enabled' => false,
        ],
    ];

    public static function setUpBeforeClass(): void
    {
        if (!InstalledVersions::isInstalled('typo3/cms-fluid-styled-content') || !InstalledVersions::isInstalled('bk2k/bootstrap-package')) {
            self::markTestSkipped('typo3/cms-fluid-styled-content and bk2k/bootstrap-package are not both installed.');
        }

        parent::setUpBeforeClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/decorative_image_rendering.csv');
        $this->setUpFrontendRootPage(
            1,
            [
                'setup' => [
                    'EXT:a11y_by_default/Tests/Functional/Fixtures/TypoScript/Rendering.typoscript',
                ],
            ],
        );
    }

    #[Test]
    public function decorativeImageIsRenderedWithEmptyAltAndWithoutTitleAndAriaHidden(): void
    {
        $image = $this->fetchImageTag('Decorative', true);

        $this->assertStringContainsString('alt=""', $image);
        $this->assertStringNotContainsString('title=', $image);
        $this->assertStringNotContainsString('aria-hidden', $image);
    }

    #[Test]
    public function informativeImageStaysUnchangedWithTheSet(): void
    {
        $image = $this->fetchImageTag('Informative', true);

        $this->assertStringContainsString('alt="ALT FROM REFERENCE"', $image);
        $this->assertStringContainsString('title="Dummy image"', $image);
    }

    #[Test]
    public function siteWithoutTheSetRendersAsBefore(): void
    {
        $image = $this->fetchImageTag('Decorative', false);

        $this->assertStringContainsString('title="Dummy image"', $image);
    }

    private function fetchImageTag(string $contentElementHeader, bool $withSet): string
    {
        $this->writeSiteConfiguration($withSet);

        $body = (string)$this->executeFrontendSubRequest(new InternalRequest('http://localhost/'))->getBody();

        $start = strpos($body, $contentElementHeader);
        $this->assertNotFalse($start, sprintf('Content element "%s" was not rendered.', $contentElementHeader));
        $imageStart = strpos($body, '<img', $start);
        $this->assertNotFalse($imageStart, sprintf('No img tag after "%s".', $contentElementHeader));
        $imageEnd = strpos($body, '>', $imageStart);
        $this->assertNotFalse($imageEnd);

        return substr($body, $imageStart, $imageEnd - $imageStart + 1);
    }

    private function writeSiteConfiguration(bool $withSet): void
    {
        $path = Environment::getConfigPath() . '/sites/testing/config.yaml';
        GeneralUtility::mkdir_deep(dirname($path));

        $dependencies = $withSet
            ? "  - bootstrap-package/content-elements\n  - fgtclb/a11y-by-default-bootstrap-package"
            : '  - bootstrap-package/content-elements';
        $configuration = <<<YAML
rootPageId: 1
base: 'http://localhost/'
dependencies:
{$dependencies}
languages:
  -
    title: English
    enabled: true
    languageId: 0
    base: /
    locale: en_US.UTF-8
    navigationTitle: English
    flag: us
YAML;

        GeneralUtility::writeFile($path, $configuration, true);
    }
}
