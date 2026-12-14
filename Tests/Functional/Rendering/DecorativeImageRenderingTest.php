<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Rendering;

use Composer\InstalledVersions;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Renders the image partial of the fluid_styled_content site set in a real frontend request. Only a rendered
 * page shows whether f:image keeps alt="" where f:media would drop it.
 *
 * Every test runs in a process of its own: Fluid loads a compiled template once per process, so the site with the
 * set and the site without it would otherwise render with whichever partial the first test resolved.
 */
#[RunTestsInSeparateProcesses]
final class DecorativeImageRenderingTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'fluid_styled_content',
    ];

    protected array $testExtensionsToLoad = [
        'a11y_by_default',
    ];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Images/dummy.jpg' => 'fileadmin/dummy.jpg',
    ];

    /**
     * The original file is rendered, so the attributes under test do not depend on a graphics processor.
     */
    protected array $configurationToUseInTestInstance = [
        'GFX' => [
            'processor_enabled' => false,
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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/decorative_image_rendering.csv');
        $this->setUpFrontendRootPage(
            1,
            [
                'setup' => [
                    'EXT:a11y_by_default/Tests/Functional/Fixtures/TypoScript/Rendering.typoscript',
                ],
            ],
        );
        // setUpFrontendRootPage() writes a template that clears the TypoScript before it, which would drop
        // the TypoScript of the site sets this test is about.
        $this->getConnectionPool()->getConnectionForTable('sys_template')->update('sys_template', ['clear' => 0], ['pid' => 1]);
    }

    #[Test]
    public function decorativeImageIsRenderedWithEmptyAltAndWithoutTitleAndAriaHidden(): void
    {
        $image = $this->fetchImageTag('Decorative', ['typo3/fluid-styled-content', 'fgtclb/a11y-by-default']);

        $this->assertStringContainsString('alt=""', $image);
        $this->assertStringNotContainsString('title=', $image);
        $this->assertStringNotContainsString('aria-hidden', $image);
    }

    #[Test]
    public function decorativeImageDoesNotFallBackToTheAlternativeOfTheFileMetadata(): void
    {
        $image = $this->fetchImageTag('Decorative', ['typo3/fluid-styled-content', 'fgtclb/a11y-by-default']);

        $this->assertStringNotContainsString('ALT FROM FILE METADATA', $image);
    }

    #[Test]
    public function informativeImageStaysUnchangedWithTheSet(): void
    {
        $image = $this->fetchImageTag('Informative', ['typo3/fluid-styled-content', 'fgtclb/a11y-by-default']);

        $this->assertStringContainsString('alt="ALT FROM REFERENCE"', $image);
        $this->assertStringContainsString('title="Dummy image"', $image);
        $this->assertStringNotContainsString('aria-hidden', $image);
    }

    #[Test]
    public function decorativeLinkedImageRendersItsAlternativeTextBecauseTheLinkNeedsAName(): void
    {
        $image = $this->fetchImageTag('DecorativeLinked', ['typo3/fluid-styled-content', 'fgtclb/a11y-by-default']);

        $this->assertStringContainsString('alt="ALT OF LINKED"', $image);
    }

    #[Test]
    public function decorativeZoomableImageRendersItsAlternativeTextBecauseTheLinkNeedsAName(): void
    {
        $image = $this->fetchImageTag('DecorativeZoom', ['typo3/fluid-styled-content', 'fgtclb/a11y-by-default']);

        $this->assertStringContainsString('alt="ALT OF ZOOM"', $image);
    }

    #[Test]
    public function siteWithoutTheSetRendersAsBefore(): void
    {
        $image = $this->fetchImageTag('Decorative', ['typo3/fluid-styled-content']);

        // f:media falls back to the alternative text of the file metadata.
        $this->assertStringContainsString('alt="ALT FROM FILE METADATA"', $image);
        $this->assertStringContainsString('title="Dummy image"', $image);
    }

    /**
     * Returns the single img tag of the content element with the given header, so an assertion cannot pass
     * on the markup of the other element.
     *
     * @param list<string> $siteSets
     */
    private function fetchImageTag(string $contentElementHeader, array $siteSets): string
    {
        $this->writeSiteConfiguration($siteSets);

        $body = (string)$this->executeFrontendSubRequest(new InternalRequest('http://localhost/'))->getBody();

        $start = strpos($body, $contentElementHeader);
        $this->assertNotFalse($start, sprintf('Content element "%s" was not rendered.', $contentElementHeader));
        $imageStart = strpos($body, '<img', $start);
        $this->assertNotFalse($imageStart, sprintf('No img tag after "%s".', $contentElementHeader));
        $imageEnd = strpos($body, '>', $imageStart);
        $this->assertNotFalse($imageEnd);

        return substr($body, $imageStart, $imageEnd - $imageStart + 1);
    }

    /**
     * @param list<string> $siteSets
     */
    private function writeSiteConfiguration(array $siteSets): void
    {
        $path = Environment::getConfigPath() . '/sites/testing/config.yaml';
        GeneralUtility::mkdir_deep(dirname($path));

        $dependencies = implode("\n", array_map(static fn(string $set): string => '  - ' . $set, $siteSets));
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
