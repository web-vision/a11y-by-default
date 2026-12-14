<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\TextContrast\View;

use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Box;
use FGTCLB\A11yByDefault\TextContrast\Measurement\LineMeasurement;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Rgb;
use FGTCLB\A11yByDefault\TextContrast\TextContrastAnalysis;
use FGTCLB\A11yByDefault\TextContrast\TextLine;
use FGTCLB\A11yByDefault\TextContrast\UnmeasurableReason;
use FGTCLB\A11yByDefault\TextContrast\View\ResultViewModelBuilder;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ResultViewModelBuilderTest extends FunctionalTestCase
{
    private const CURRENT_SHA1 = '3d148ed9731de58721eb9ef687c877cd63418bff';

    protected array $testExtensionsToLoad = [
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

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Database/TextContrastScenario.csv');
        $this->setUpBackendUser(1);
    }

    private function file(): File
    {
        return $this->get(ResourceFactory::class)->getFileObject(3);
    }

    private function language(string $code = 'default'): LanguageService
    {
        return $this->get(LanguageServiceFactory::class)->create($code);
    }

    /**
     * @param list<TextLine> $lines
     */
    private function analysis(array $lines, CheckSeverity $severity = CheckSeverity::OK, string $sha1 = self::CURRENT_SHA1, int $width = 200, int $height = 100): TextContrastAnalysis
    {
        return new TextContrastAnalysis(3, $sha1, 0, $severity, 'fake', 'fake-model', 1765000000, $width, $height, $lines);
    }

    private function measured(CheckSeverity $severity, float $worst = 2.5, bool $isLogo = false, Box $box = new Box(10, 20, 60, 40)): TextLine
    {
        return new TextLine('Headline', $box, new Rgb(255, 255, 255), $isLogo, new LineMeasurement($worst, $worst, 0.0, 3), null, $severity);
    }

    /**
     * @return array<string, mixed>
     */
    private function build(?TextContrastAnalysis $analysis, string $language = 'default', bool $mayAnalyze = true): array
    {
        return $this->get(ResultViewModelBuilder::class)->build($this->file(), $analysis, $mayAnalyze, $this->language($language));
    }

    #[Test]
    public function uncheckedWithoutAnalysis(): void
    {
        $model = $this->build(null);

        $this->assertSame(3, $model['fileUid']);
        $this->assertSame('unchecked', $model['state']);
        $this->assertNull($model['severity']);
        $this->assertSame('not checked yet', $model['summary']);
        $this->assertSame([], $model['lines']);
        $this->assertTrue($model['mayAnalyze']);
    }

    #[Test]
    public function staleAnalysisIsUnchecked(): void
    {
        $model = $this->build($this->analysis([$this->measured(CheckSeverity::WARNING)], CheckSeverity::WARNING, 'stale'));

        $this->assertSame('unchecked', $model['state']);
        $this->assertNull($model['severity']);
        $this->assertSame([], $model['lines']);
    }

    #[Test]
    public function linesCarryPercentBoxes(): void
    {
        $model = $this->build($this->analysis([$this->measured(CheckSeverity::WARNING)], CheckSeverity::WARNING));

        $this->assertSame('checked', $model['state']);
        $this->assertSame('warning', $model['severity']);
        $this->assertSame(1, $model['lines'][0]['number']);
        $this->assertSame(5.0, $model['lines'][0]['left']);
        $this->assertSame(20.0, $model['lines'][0]['top']);
        $this->assertSame(25.0, $model['lines'][0]['width']);
        $this->assertSame(20.0, $model['lines'][0]['height']);
        $this->assertSame('2.5', $model['lines'][0]['ratio']);
    }

    #[Test]
    public function linesCarryTheShareOfTooWeakSections(): void
    {
        $partly = new TextLine('Headline', new Box(10, 20, 60, 40), new Rgb(255, 255, 255), false, new LineMeasurement(2.5, 6.0, 0.304, 10), null, CheckSeverity::WARNING);
        $unmeasurable = new TextLine('Text', new Box(0, 0, 20, 10), null, false, null, UnmeasurableReason::NO_COLOR, CheckSeverity::INFO);

        $model = $this->build($this->analysis([$partly, $unmeasurable], CheckSeverity::WARNING), 'default');

        $this->assertSame(30, $model['lines'][0]['failShare']);
        $this->assertSame('30 % of sections too weak', $model['lines'][0]['failShareLabel']);
        $this->assertNull($model['lines'][1]['failShare']);
        $this->assertNull($model['lines'][1]['failShareLabel']);
    }

    /**
     * A single weak strip in a long line must not read as "0 %", nor a single
     * passing strip as "100 %".
     */
    #[Test]
    public function shareOfTooWeakSectionsNeverRoundsToTheExtremes(): void
    {
        $model = $this->build($this->analysis([
            new TextLine('A', new Box(0, 0, 20, 10), new Rgb(0, 0, 0), false, new LineMeasurement(4.0, 9.0, 0.003, 300), null, CheckSeverity::INFO),
            new TextLine('B', new Box(0, 0, 20, 10), new Rgb(0, 0, 0), false, new LineMeasurement(1.5, 4.6, 0.997, 300), null, CheckSeverity::WARNING),
            $this->measured(CheckSeverity::OK, 7.0),
        ], CheckSeverity::WARNING));

        $this->assertSame(1, $model['lines'][0]['failShare']);
        $this->assertSame(99, $model['lines'][1]['failShare']);
        $this->assertSame(0, $model['lines'][2]['failShare']);
        $this->assertSame('0 % of sections too weak', $model['lines'][2]['failShareLabel']);
    }

    #[Test]
    public function ratioIsTruncatedAndUsesTheEditorsDecimalSeparator(): void
    {
        $model = $this->build($this->analysis([$this->measured(CheckSeverity::WARNING, 2.96)], CheckSeverity::WARNING), 'default');

        $this->assertSame('2.9', $model['lines'][0]['ratio']);
        $this->assertStringContainsString('2.9 : 1', $model['summary']);
    }

    #[Test]
    public function summaryCountsOnlyTheLinesItQuotesARatioFor(): void
    {
        $transparent = new TextLine('Text', new Box(0, 0, 20, 10), null, false, null, UnmeasurableReason::TRANSPARENT, CheckSeverity::INFO);

        $model = $this->build($this->analysis([$this->measured(CheckSeverity::INFO, 3.6), $transparent, $transparent], CheckSeverity::INFO));

        $this->assertStringContainsString('(places: 1, weakest 3.6 : 1)', $model['summary']);
    }

    #[Test]
    public function noTextFlag(): void
    {
        $model = $this->build($this->analysis([]));

        $this->assertTrue($model['noText']);
        $this->assertSame('checked', $model['state']);
        $this->assertSame('ok', $model['severity']);
        $this->assertSame('No text found', $model['summary']);
    }

    #[Test]
    public function okSummaryForPassingLines(): void
    {
        $model = $this->build($this->analysis([$this->measured(CheckSeverity::OK, 7.0)]));

        $this->assertFalse($model['noText']);
        $this->assertSame('OK', $model['summary']);
    }

    #[Test]
    public function findingsUseTheImpactLevelsOfThePanel(): void
    {
        $model = $this->build($this->analysis([
            $this->measured(CheckSeverity::WARNING),
            $this->measured(CheckSeverity::INFO, 4.0),
        ], CheckSeverity::WARNING));

        $this->assertSame('Moderate', $model['severityLabel']);
        $this->assertSame('warning', $model['variant']);
        $this->assertSame(['Moderate', 'Minor'], array_column($model['lines'], 'severityLabel'));
        $this->assertSame(['warning', 'secondary'], array_column($model['lines'], 'variant'));
    }

    #[Test]
    public function passingAndUncheckedResultsGetNoLevelBadge(): void
    {
        $this->assertSame('', $this->build(null)['severityLabel']);
        $this->assertSame('', $this->build($this->analysis([$this->measured(CheckSeverity::OK, 7.0)]))['severityLabel']);
        $this->assertSame('', $this->build($this->analysis([]))['severityLabel']);
    }

    #[Test]
    public function logoLineIsLabelledExempt(): void
    {
        $model = $this->build($this->analysis([$this->measured(CheckSeverity::OK, 1.1, true)]));

        $this->assertTrue($model['lines'][0]['isLogo']);
        $this->assertSame('Logo – exempt', $model['lines'][0]['severityLabel']);
    }

    #[Test]
    public function transparentLineCarriesReasonLabel(): void
    {
        $line = new TextLine('Text', new Box(0, 0, 20, 10), new Rgb(255, 255, 255), false, null, UnmeasurableReason::TRANSPARENT, CheckSeverity::INFO);

        $model = $this->build($this->analysis([$line], CheckSeverity::INFO));

        $this->assertNull($model['lines'][0]['ratio']);
        $this->assertStringContainsString('transparent', (string)$model['lines'][0]['unmeasurableLabel']);
        $this->assertSame('Text in the image could not be measured – please check', $model['summary']);
    }

    #[Test]
    public function infoCausedByAnUnmeasurableLineDoesNotQuoteAPassingRatio(): void
    {
        $unmeasurable = new TextLine('Text', new Box(0, 0, 20, 10), null, false, null, UnmeasurableReason::NO_COLOR, CheckSeverity::INFO);

        $model = $this->build($this->analysis([$unmeasurable, $this->measured(CheckSeverity::OK, 8.0)], CheckSeverity::INFO));

        $this->assertSame('Text in the image could not be measured – please check', $model['summary']);
    }

    #[Test]
    public function previewUrlPointsToAProcessedImage(): void
    {
        $model = $this->build($this->analysis([$this->measured(CheckSeverity::OK, 7.0)]));

        $this->assertStringContainsString('_processed_/', (string)$model['previewUrl']);
    }

    /**
     * The view only shows the preview next to a current result; the metadata
     * form renders the full view for every image and must not pay for
     * processing one before there is anything to show.
     */
    #[Test]
    public function fullModelWithoutCurrentAnalysisDoesNotProcessTheFile(): void
    {
        $file = $this->getMockBuilder(File::class)->disableOriginalConstructor()->getMock();
        $file->method('getUid')->willReturn(3);
        $file->method('getSha1')->willReturn(self::CURRENT_SHA1);
        $file->expects($this->never())->method('process');

        $builder = $this->get(ResultViewModelBuilder::class);
        foreach ([null, $this->analysis([$this->measured(CheckSeverity::OK, 7.0)], CheckSeverity::OK, 'stale')] as $analysis) {
            $model = $builder->build($file, $analysis, true, $this->language());

            $this->assertSame('unchecked', $model['state']);
            $this->assertNull($model['previewUrl']);
        }
    }

    /**
     * The hint row renders with every content element form; it never shows the
     * preview, so it must not pay for processing one.
     */
    #[Test]
    public function rowModelDoesNotProcessTheFile(): void
    {
        $file = $this->getMockBuilder(File::class)->disableOriginalConstructor()->getMock();
        $file->method('getUid')->willReturn(3);
        $file->expects($this->never())->method('process');

        $model = $this->get(ResultViewModelBuilder::class)->buildRow($file, null, true, $this->language());

        $this->assertNull($model['previewUrl']);
        $this->assertSame('unchecked', $model['state']);
    }

    #[Test]
    public function measuredLineHasNoUnmeasurableLabel(): void
    {
        $model = $this->build($this->analysis([$this->measured(CheckSeverity::INFO, 4.0)], CheckSeverity::INFO));

        $this->assertNull($model['lines'][0]['unmeasurableLabel']);
    }
}
