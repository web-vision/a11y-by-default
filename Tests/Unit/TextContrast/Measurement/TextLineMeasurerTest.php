<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\TextContrast\Measurement;

use FGTCLB\A11yByDefault\TextContrast\Measurement\Box;
use FGTCLB\A11yByDefault\TextContrast\Measurement\ContrastMath;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Rgb;
use FGTCLB\A11yByDefault\TextContrast\Measurement\RgbImage;
use FGTCLB\A11yByDefault\TextContrast\Measurement\TextLineMeasurer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TextLineMeasurerTest extends UnitTestCase
{
    private function fixture(string $name): RgbImage
    {
        $data = file_get_contents(__DIR__ . '/../../Fixtures/TextContrast/' . $name);
        $this->assertNotFalse($data);

        return RgbImage::fromBinary($data);
    }

    private function rgb(string $hex): Rgb
    {
        $rgb = Rgb::fromHex($hex);
        $this->assertNotNull($rgb);

        return $rgb;
    }

    /**
     * @return array<string, array{string, list<int>, string, float, float, float}>
     */
    public static function referenceMeasurements(): array
    {
        return [
            'g02 borderline pass' => ['g02_small_borderline.png', [41, 43, 384, 61], '#767676', 4.5422, 4.5422, 0.0],
            'g02 borderline fail' => ['g02_small_borderline.png', [41, 113, 407, 131], '#777777', 4.4781, 4.4781, 1.0],
            'g05 scrim headline' => ['g05_scrim.png', [326, 60, 852, 119], '#FFFFFF', 8.0633, 19.5616, 0.0],
            'g05 scrim caption' => ['g05_scrim.png', [423, 569, 940, 620], '#FFFFFF', 1.2141, 18.0962, 0.3636],
            'g12 hairline' => ['g12_form_ui.png', [42, 493, 229, 507], '#999999', 2.6594, 2.6594, 1.0],
            'g13 colorful' => ['g13_colorful.png', [67, 342, 851, 413], '#000000', 3.3511, 9.9971, 0.1515],
            'g01 gradient' => ['g01_gradient.png', [62, 92, 1015, 148], '#FFFFFF', 1.4115, 16.6712, 0.5128],
        ];
    }

    /**
     * @param list<int> $box
     */
    #[Test]
    #[DataProvider('referenceMeasurements')]
    public function measureMatchesReference(string $file, array $box, string $color, float $worst, float $best, float $failShare): void
    {
        $result = (new TextLineMeasurer())->measure($this->fixture($file), new Box(...$box), $this->rgb($color));

        $this->assertNotNull($result);
        $this->assertEqualsWithDelta($worst, $result->worst, 0.05);
        $this->assertEqualsWithDelta($best, $result->best, 0.05);
        $this->assertEqualsWithDelta($failShare, $result->failShare, 0.02);
        $this->assertGreaterThan(0, $result->strips);
    }

    /**
     * @return array<string, array{string, list<int>, string, string}>
     */
    public static function snapCases(): array
    {
        return [
            'g12' => ['g12_form_ui.png', [40, 491, 230, 511], '#B5B5B5', '#B6B6B6'],
            'g03' => ['g03_large_vs_small.png', [40, 57, 796, 114], '#919191', '#949494'],
        ];
    }

    /**
     * @param list<int> $box
     */
    #[Test]
    #[DataProvider('snapCases')]
    public function snapColorMatchesReference(string $file, array $box, string $claimed, string $expected): void
    {
        $snapped = (new TextLineMeasurer())->snapColor($this->fixture($file), new Box(...$box), $this->rgb($claimed));

        $this->assertSame($expected, $snapped->toHex());
    }

    #[Test]
    public function snapColorBreaksTiesInScanOrder(): void
    {
        $gd = imagecreatetruecolor(10, 1);
        $this->assertNotFalse($gd);
        foreach (range(0, 9) as $x) {
            imagesetpixel($gd, $x, 0, $x % 2 === 0 ? 0x000000 : 0x020000);
        }
        ob_start();
        imagepng($gd);
        $image = RgbImage::fromBinary((string)ob_get_clean());

        $snapped = (new TextLineMeasurer())->snapColor($image, new Box(0, 0, 10, 1), $this->rgb('#010000'));

        $this->assertSame('#000000', $snapped->toHex());
    }

    #[Test]
    public function uniformAreaIsNotMeasurable(): void
    {
        $result = (new TextLineMeasurer())->measure(
            $this->fixture('g02_small_borderline.png'),
            new Box(600, 250, 800, 320),
            $this->rgb('#767676'),
        );

        $this->assertNull($result);
    }

    /**
     * Within 40 (L1) of the background, the default first tolerance takes the
     * background for glyphs. The mid-grey pair lies outside it and guards the
     * regular path.
     *
     * @return array<string, array{string, string}>
     */
    public static function lowContrastText(): array
    {
        return [
            '#F5F5F5 on white' => ['#F5F5F5', '#FFFFFF'],
            '#FAFAFA on white' => ['#FAFAFA', '#FFFFFF'],
            '#333333 on #3C3C3C' => ['#333333', '#3C3C3C'],
            '#777777 on #999999' => ['#777777', '#999999'],
        ];
    }

    #[Test]
    #[DataProvider('lowContrastText')]
    public function lowContrastTextIsMeasured(string $text, string $background): void
    {
        $image = $this->strokes($this->rgb($text), $this->rgb($background));

        $result = (new TextLineMeasurer())->measure($image, new Box(0, 0, 300, 40), $this->rgb($text));

        $this->assertNotNull($result);
        $this->assertEqualsWithDelta(ContrastMath::ratio($this->rgb($text), $this->rgb($background)), $result->worst, 0.01);
        $this->assertSame(1.0, $result->failShare);
    }

    #[Test]
    public function uniformAreaMeasuredWithItsOwnColourIsNotMeasurable(): void
    {
        $white = $this->rgb('#FFFFFF');

        $result = (new TextLineMeasurer())->measure($this->strokes($white, $white), new Box(0, 0, 300, 40), $white);

        $this->assertNull($result);
    }

    /**
     * Vertical 3 px strokes, 9 px apart, as a stand-in for a line of glyphs.
     */
    private function strokes(Rgb $text, Rgb $background): RgbImage
    {
        $gd = imagecreatetruecolor(300, 40);
        $this->assertNotFalse($gd);
        imagefilledrectangle($gd, 0, 0, 299, 39, ($background->r << 16) | ($background->g << 8) | $background->b);
        for ($x = 10; $x < 290; $x += 12) {
            imagefilledrectangle($gd, $x, 10, $x + 2, 29, ($text->r << 16) | ($text->g << 8) | $text->b);
        }
        ob_start();
        imagepng($gd);

        return RgbImage::fromBinary((string)ob_get_clean());
    }

    /**
     * @return array<string, array{int, bool}>
     */
    public static function backgrounds(): array
    {
        return [
            'transparent' => [127, true],
            'opaque grey' => [0, false],
        ];
    }

    #[Test]
    #[DataProvider('backgrounds')]
    public function transparentBackgroundIsDetected(int $alpha, bool $expected): void
    {
        $gd = imagecreatetruecolor(100, 40);
        $this->assertNotFalse($gd);
        imagealphablending($gd, false);
        imagesavealpha($gd, true);
        $background = imagecolorallocatealpha($gd, 128, 128, 128, max(0, min(127, $alpha)));
        $white = imagecolorallocatealpha($gd, 255, 255, 255, 0);
        $this->assertNotFalse($background);
        $this->assertNotFalse($white);
        imagefilledrectangle($gd, 0, 0, 99, 39, $background);
        foreach ([10, 40, 70] as $x) {
            imagefilledrectangle($gd, $x, 10, $x + 14, 29, $white);
        }
        ob_start();
        imagepng($gd);
        $image = RgbImage::fromBinary((string)ob_get_clean());

        $this->assertSame($expected, (new TextLineMeasurer())->isOnTransparentBackground($image, new Box(0, 0, 100, 40)));
    }
}
