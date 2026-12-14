<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\AltText;

use FGTCLB\A11yByDefault\AltText\AltTextGenerator;
use FGTCLB\A11yByDefault\AltText\AltTextPromptBuilder;
use FGTCLB\A11yByDefault\AltText\RecordLanguageResolver;
use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Exception\VisionProviderUnavailableException;
use FGTCLB\A11yByDefault\Imaging\GdImagePreprocessor;
use FGTCLB\A11yByDefault\Imaging\ImagePreprocessorInterface;
use FGTCLB\A11yByDefault\Vision\ImageDescriptionResult;
use FGTCLB\A11yByDefault\Vision\VisionProviderInterface;
use FGTCLB\A11yByDefault\Vision\VisionServiceFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * RecordLanguageResolver and AltTextPromptBuilder are both final, so -- as in
 * AiAltTextControllerTest and GenerateAltTextCommandTest -- real container
 * instances are used here and only the vision provider is faked.
 */
final class AltTextGeneratorTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    private function buildGenerator(?callable $configureProvider = null): AltTextGenerator
    {
        /** @var VisionProviderInterface&MockObject $provider */
        $provider = $this->createMock(VisionProviderInterface::class);
        if ($configureProvider !== null) {
            $configureProvider($provider);
        } else {
            $provider->method('describeImage')->willReturn(
                new ImageDescriptionResult('A generated description.', 'fake', 'fake-model', 1)
            );
        }

        $provider->method('getProviderName')->willReturn('ollama');
        $provider->method('isAvailable')->willReturn(true);

        return new AltTextGenerator(
            new VisionServiceFactory([$provider], $this->get(FeatureToggles::class)),
            $this->get(RecordLanguageResolver::class),
            $this->get(AltTextPromptBuilder::class),
            // These tests hand in mocked FileInterface objects or run without a
            // graphics processor, so FAL processing has nothing to do here --
            // the GD implementation is what actually runs in either case.
            $this->get(GdImagePreprocessor::class),
        );
    }

    private function writeTestSiteConfiguration(): void
    {
        $path = Environment::getConfigPath() . '/sites/testing/config.yaml';
        GeneralUtility::mkdir_deep(dirname($path));

        $configuration = <<<'YAML'
rootPageId: 1
base: 'http://localhost/'
languages:
  -
    title: English
    enabled: true
    languageId: 0
    base: /
    locale: en_US.UTF-8
    navigationTitle: English
    flag: us
  -
    title: Deutsch
    enabled: true
    languageId: 1
    base: /de/
    locale: de_DE.UTF-8
    navigationTitle: Deutsch
    flag: de
YAML;

        GeneralUtility::writeFile($path, $configuration, true);
    }

    private function fileWithPngContents(): FileInterface
    {
        $image = imagecreatetruecolor(10, 10);
        $this->assertNotFalse($image);
        ob_start();
        imagepng($image);
        $binary = (string)ob_get_clean();

        $path = Environment::getVarPath() . '/a11y-generator.png';
        GeneralUtility::mkdir_deep(dirname($path));
        file_put_contents($path, $binary);

        $file = $this->createMock(FileInterface::class);
        $file->method('getForLocalProcessing')->willReturn($path);

        return $file;
    }

    #[Test]
    public function preprocessesTheFileAndReturnsTheVisionProvidersResult(): void
    {
        $expectedResult = new ImageDescriptionResult('A generated description.', 'fake', 'fake-model', 1);

        $result = $this->buildGenerator(
            configureProvider: function (VisionProviderInterface&MockObject $provider) use ($expectedResult): void {
                $provider->expects(self::once())
                    ->method('describeImage')
                    ->with(self::isString(), 'image/png', self::stringContains('BITV 2.0'))
                    ->willReturn($expectedResult);
            }
        )->generate($this->fileWithPngContents(), 0);

        $this->assertSame($expectedResult, $result);
    }

    #[Test]
    public function resolvesTheLanguageFromTheGivenSiteAndPassesItToThePrompt(): void
    {
        $this->writeTestSiteConfiguration();
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('testing');

        $this->buildGenerator(
            configureProvider: function (VisionProviderInterface&MockObject $provider): void {
                $provider->expects(self::once())
                    ->method('describeImage')
                    ->with(self::anything(), self::anything(), self::stringContains('ISO 639-1 code "de"'))
                    ->willReturn(new ImageDescriptionResult('Eine Beschreibung.', 'fake', 'fake-model', 1));
            }
        )->generate($this->fileWithPngContents(), 1, 0, $site);
    }

    /**
     * A batch run over a misconfigured installation used to scale and
     * re-encode every image before finding out no provider is available --
     * pure waste, and on a large media library not a cheap one.
     */
    #[Test]
    public function doesNotPreprocessTheFileWhenNoProviderIsAvailable(): void
    {
        $provider = $this->createMock(VisionProviderInterface::class);
        $provider->method('getProviderName')->willReturn('ollama');
        $provider->method('isAvailable')->willReturn(false);
        $factory = new VisionServiceFactory([$provider], $this->get(FeatureToggles::class));

        /** @var ImagePreprocessorInterface&MockObject $preprocessor */
        $preprocessor = $this->createMock(ImagePreprocessorInterface::class);
        $preprocessor->expects($this->never())->method('prepare');

        $generator = new AltTextGenerator(
            $factory,
            $this->get(RecordLanguageResolver::class),
            $this->get(AltTextPromptBuilder::class),
            $preprocessor,
        );

        $this->expectException(VisionProviderUnavailableException::class);

        $generator->generate($this->fileWithPngContents(), 0);
    }
}
