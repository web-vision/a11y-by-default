<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\TextContrast;

use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\Imaging\ImagePreprocessorInterface;
use FGTCLB\A11yByDefault\Tests\Unit\TextContrast\CreatesVisionProviders;
use FGTCLB\A11yByDefault\TextContrast\Measurement\TextLineMeasurer;
use FGTCLB\A11yByDefault\TextContrast\TextContrastAnalysis;
use FGTCLB\A11yByDefault\TextContrast\TextContrastAnalyzer;
use FGTCLB\A11yByDefault\TextContrast\TextContrastRating;
use FGTCLB\A11yByDefault\TextContrast\TextContrastRepository;
use FGTCLB\A11yByDefault\TextContrast\TextLocator;
use FGTCLB\A11yByDefault\TextContrast\UnmeasurableReason;
use FGTCLB\A11yByDefault\Vision\StructuredOutputProviderInterface;
use FGTCLB\A11yByDefault\Vision\StructuredVisionResult;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The vision provider is faked; no test calls a real model.
 *
 * Tests/Functional/Fixtures/Images/transparent_text.png was generated once
 * with GD and committed:
 *
 *     $image = imagecreatetruecolor(400, 200);
 *     imagealphablending($image, false);
 *     imagesavealpha($image, true);
 *     imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
 *     $white = imagecolorallocatealpha($image, 255, 255, 255, 0);
 *     for ($i = 0; $i < 10; $i++) {
 *         imagefilledrectangle($image, 60 + $i * 28, 85, 63 + $i * 28, 114, $white);
 *     }
 *     imagepng($image, 'transparent_text.png', 9);
 */
final class TextContrastAnalyzerTest extends FunctionalTestCase
{
    use CreatesVisionProviders;

    private const G05_SCRIM = 1;
    private const TRANSPARENT_TEXT = 2;
    private const DUMMY_FLAT = 3;
    private const B04_SMALL_GREY_XXL = 4;

    private const G05_LINES = [
        ['text' => 'Headline', 'bbox' => [326, 60, 852, 119], 'color' => '#FFFFFF', 'is_logo' => false],
        ['text' => 'Caption', 'bbox' => [423, 569, 940, 620], 'color' => '#FFFFFF', 'is_logo' => false],
    ];

    protected array $testExtensionsToLoad = [
        'a11y_by_default',
    ];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Unit/Fixtures/TextContrast/g05_scrim.png' => 'fileadmin/g05_scrim.png',
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Images/transparent_text.png' => 'fileadmin/transparent_text.png',
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Images/dummy.jpg' => 'fileadmin/dummy.jpg',
        'typo3conf/ext/a11y_by_default/Tests/Unit/Fixtures/TextContrast/b04_small_grey_xxl.png' => 'fileadmin/b04_small_grey_xxl.png',
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Files/document.txt' => 'fileadmin/document.txt',
    ];

    protected array $configurationToUseInTestInstance = [
        'GFX' => [
            'processor_enabled' => false,
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/TextContrastScenario.csv');
    }

    /**
     * @param (callable(StructuredOutputProviderInterface&MockObject): void)|list<array<string, mixed>> $answer
     *        the lines the model returns, or a callback configuring the provider itself
     */
    private function analyzer(callable|array $answer): TextContrastAnalyzer
    {
        $provider = $this->createStructuredProvider();
        if (is_callable($answer)) {
            $answer($provider);
        } else {
            $provider->method('generateStructured')->willReturn(
                new StructuredVisionResult(['texts' => $answer], 'fake', 'fake-model', 1)
            );
        }

        $factory = $this->createVisionFactory($provider);

        return new TextContrastAnalyzer(
            $this->get(ImagePreprocessorInterface::class),
            new TextLocator($factory),
            new TextLineMeasurer(),
            new TextContrastRating(),
            $this->get(TextContrastRepository::class),
            $this->get(Context::class),
        );
    }

    private function file(int $uid): File
    {
        return $this->get(ResourceFactory::class)->getFileObject($uid);
    }

    private function stored(int $fileUid): TextContrastAnalysis
    {
        $analysis = $this->get(TextContrastRepository::class)->findByFileUid($fileUid);
        $this->assertNotNull($analysis);

        return $analysis;
    }

    #[Test]
    public function analyzesAndStoresLines(): void
    {
        $file = $this->file(self::G05_SCRIM);

        $this->analyzer(self::G05_LINES)->analyze($file);

        $analysis = $this->stored(self::G05_SCRIM);
        $this->assertSame(CheckSeverity::WARNING, $analysis->severity);
        $this->assertCount(2, $analysis->lines);
        $this->assertSame(CheckSeverity::OK, $analysis->lines[0]->severity);
        $this->assertEqualsWithDelta(8.06, $analysis->lines[0]->measurement?->worst, 0.05);
        $this->assertSame(CheckSeverity::WARNING, $analysis->lines[1]->severity);
        $this->assertEqualsWithDelta(1.21, $analysis->lines[1]->measurement?->worst, 0.05);
        $this->assertSame($file->getSha1(), $analysis->sha1);
        $this->assertSame(1008, $analysis->imageWidth);
        $this->assertSame(672, $analysis->imageHeight);
        $this->assertSame('fake', $analysis->provider);
        $this->assertSame('fake-model', $analysis->model);
    }

    /**
     * Small, thin text loses contrast when the image is scaled down for the
     * model (6.3 / 3.92 / 2.39 here); measuring the original keeps the
     * reference values.
     */
    #[Test]
    public function downscaledImageIsMeasuredAtOriginalSize(): void
    {
        $analyzer = $this->analyzer(function (StructuredOutputProviderInterface&MockObject $provider): void {
            $provider->expects(self::once())
                ->method('generateStructured')
                ->with(self::anything(), self::anything(), self::stringContains('The image is 1456 x 819 pixels'))
                ->willReturn(new StructuredVisionResult(['texts' => [
                    ['text' => 'One', 'bbox' => [45, 137, 649, 152], 'color' => '#474747', 'is_logo' => false],
                    ['text' => 'Two', 'bbox' => [45, 319, 654, 334], 'color' => '#686868', 'is_logo' => false],
                    ['text' => 'Three', 'bbox' => [45, 501, 644, 516], 'color' => '#8D8D8D', 'is_logo' => false],
                ]], 'fake', 'fake-model', 1));
        });

        $analyzer->analyze($this->file(self::B04_SMALL_GREY_XXL));

        $analysis = $this->stored(self::B04_SMALL_GREY_XXL);
        $this->assertSame(3200, $analysis->imageWidth);
        $this->assertSame(1800, $analysis->imageHeight);
        $this->assertSame([95, 298, 1430, 338], $analysis->lines[0]->box->toArray());
        $this->assertEqualsWithDelta(7.04, $analysis->lines[0]->measurement?->worst, 0.05);
        $this->assertEqualsWithDelta(4.22, $analysis->lines[1]->measurement?->worst, 0.05);
        $this->assertEqualsWithDelta(2.51, $analysis->lines[2]->measurement?->worst, 0.05);
        $this->assertSame(
            [CheckSeverity::OK, CheckSeverity::INFO, CheckSeverity::WARNING],
            array_map(static fn($line): CheckSeverity => $line->severity, $analysis->lines)
        );
        $this->assertSame(CheckSeverity::WARNING, $analysis->severity);
    }

    /**
     * Stored so that the same image is not paid for again.
     */
    #[Test]
    public function imageWithoutTextIsStoredAsOk(): void
    {
        $this->analyzer([])->analyze($this->file(self::G05_SCRIM));

        $analysis = $this->stored(self::G05_SCRIM);
        $this->assertSame(CheckSeverity::OK, $analysis->severity);
        $this->assertSame([], $analysis->lines);
    }

    #[Test]
    public function logoLineIsOkEvenWithLowContrast(): void
    {
        $lines = self::G05_LINES;
        $lines[1]['is_logo'] = true;

        $this->analyzer($lines)->analyze($this->file(self::G05_SCRIM));

        $analysis = $this->stored(self::G05_SCRIM);
        $this->assertSame(CheckSeverity::OK, $analysis->lines[1]->severity);
        $this->assertTrue($analysis->lines[1]->isLogo);
        $this->assertSame(CheckSeverity::OK, $analysis->severity);
    }

    #[Test]
    public function providerFailureStoresNothingAndKeepsOldResult(): void
    {
        $file = $this->file(self::G05_SCRIM);
        $this->analyzer(self::G05_LINES)->analyze($file);
        $before = $this->stored(self::G05_SCRIM);

        $failing = $this->analyzer(static function (StructuredOutputProviderInterface&MockObject $provider): void {
            $provider->method('generateStructured')->willThrowException(new \RuntimeException('Provider refused.', 1797261006));
        });
        try {
            $failing->analyze($file);
            $this->fail('The provider failure was swallowed.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(1797261006, $exception->getCode());
        }

        $this->assertEquals($before, $this->stored(self::G05_SCRIM));
    }

    #[Test]
    public function answerOfTheWrongShapeStoresNothing(): void
    {
        $analyzer = $this->analyzer(static function (StructuredOutputProviderInterface&MockObject $provider): void {
            $provider->method('generateStructured')->willReturn(new StructuredVisionResult(['lines' => []], 'fake', 'fake-model', 1));
        });
        try {
            $analyzer->analyze($this->file(self::G05_SCRIM));
            $this->fail('An answer without a text list was accepted.');
        } catch (\UnexpectedValueException $exception) {
            $this->assertSame(1797261005, $exception->getCode());
        }

        $this->assertNull($this->get(TextContrastRepository::class)->findByFileUid(self::G05_SCRIM));
    }

    #[Test]
    public function lineWithoutColourIsNotMeasurableNote(): void
    {
        $lines = [self::G05_LINES[0]];
        $lines[0]['color'] = '?';

        $this->analyzer($lines)->analyze($this->file(self::G05_SCRIM));

        $line = $this->stored(self::G05_SCRIM)->lines[0];
        $this->assertSame(CheckSeverity::INFO, $line->severity);
        $this->assertNull($line->measurement);
        $this->assertSame(UnmeasurableReason::NO_COLOR, $line->reason);
    }

    /**
     * White on the image laid on white would measure 1:1; the real
     * background only exists on the page.
     */
    #[Test]
    public function transparentBackgroundIsNotMeasurableNote(): void
    {
        $this->analyzer([
            ['text' => 'Overlay', 'bbox' => [50, 80, 350, 120], 'color' => '#FFFFFF', 'is_logo' => false],
        ])->analyze($this->file(self::TRANSPARENT_TEXT));

        $analysis = $this->stored(self::TRANSPARENT_TEXT);
        $this->assertSame(CheckSeverity::INFO, $analysis->lines[0]->severity);
        $this->assertNull($analysis->lines[0]->measurement);
        $this->assertSame(UnmeasurableReason::TRANSPARENT, $analysis->lines[0]->reason);
        $this->assertSame(CheckSeverity::INFO, $analysis->severity);
    }

    /**
     * dummy.jpg is one flat colour: a line the model reports there has no
     * glyphs to measure. The reason keeps it when the result is loaded again.
     */
    #[Test]
    public function lineWithoutGlyphsIsNotMeasurableNote(): void
    {
        $this->analyzer([
            ['text' => 'Phantom', 'bbox' => [20, 30, 180, 70], 'color' => '#79A0C9', 'is_logo' => false],
        ])->analyze($this->file(self::DUMMY_FLAT));

        $analysis = $this->stored(self::DUMMY_FLAT);
        $this->assertCount(1, $analysis->lines);
        $this->assertSame(CheckSeverity::INFO, $analysis->lines[0]->severity);
        $this->assertNull($analysis->lines[0]->measurement);
        $this->assertSame(UnmeasurableReason::NO_GLYPHS, $analysis->lines[0]->reason);
        $this->assertSame(CheckSeverity::INFO, $analysis->severity);
    }

    #[Test]
    public function storesModificationTime(): void
    {
        $file = $this->file(self::G05_SCRIM);

        $this->analyzer(self::G05_LINES)->analyze($file);

        $this->assertSame($file->getModificationTime(), $this->stored(self::G05_SCRIM)->fileModificationTime);
    }

    #[Test]
    public function storesTheAnalysisTimeFromTheContext(): void
    {
        $this->get(Context::class)->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@1765101234')));

        $this->analyzer([])->analyze($this->file(self::G05_SCRIM));

        $this->assertSame(1765101234, $this->stored(self::G05_SCRIM)->analyzedAt);
    }
}
