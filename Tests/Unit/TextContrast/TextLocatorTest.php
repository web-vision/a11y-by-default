<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\TextContrast;

use FGTCLB\A11yByDefault\TextContrast\Measurement\Box;
use FGTCLB\A11yByDefault\TextContrast\TextLocator;
use FGTCLB\A11yByDefault\TextContrast\VisionPayload;
use FGTCLB\A11yByDefault\Vision\StructuredVisionResult;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TextLocatorTest extends UnitTestCase
{
    use CreatesVisionProviders;

    /**
     * @param array<mixed> $data
     */
    private function locator(array $data, ?\Closure $inspect = null): TextLocator
    {
        $provider = $this->createStructuredProvider();
        $provider->method('generateStructured')->willReturnCallback(
            static function (string $image, string $mime, string $prompt, array $schema, string $name) use ($data, $inspect): StructuredVisionResult {
                if ($inspect !== null) {
                    $inspect($image, $mime, $prompt, $schema, $name);
                }

                return new StructuredVisionResult($data, 'anthropic', 'claude-x', 10);
            },
        );
        $factory = $this->createVisionFactory($provider);

        return new TextLocator($factory);
    }

    private function payload(): VisionPayload
    {
        return new VisionPayload('BYTES', 'image/png', 120, 80);
    }

    /**
     * @return array<string, mixed>
     */
    private static function line(mixed $bbox, string $color = '#ff0000', string $text = 'Sale'): array
    {
        return ['text' => $text, 'bbox' => $bbox, 'color' => $color, 'is_logo' => false];
    }

    #[Test]
    public function promptNamesImageSizeAndSchemaIsSent(): void
    {
        $seen = [];
        $this->locator(['texts' => []], static function (...$args) use (&$seen): void {
            $seen = $args;
        })->locate($this->payload());

        $this->assertSame('BYTES', $seen[0]);
        $this->assertSame('image/png', $seen[1]);
        $this->assertStringContainsString('The image is 120 x 80 pixels', $seen[2]);
        $this->assertSame('image_text_lines', $seen[4]);
        $this->assertSame(['texts'], $seen[3]['required']);
    }

    #[Test]
    public function parsesLinesIntoLocatedLines(): void
    {
        $result = $this->locator(['texts' => [self::line([10, 5, 60, 25])]])->locate($this->payload());

        $this->assertCount(1, $result->lines);
        $this->assertSame('Sale', $result->lines[0]->text);
        $this->assertEquals(new Box(10, 5, 60, 25), $result->lines[0]->box);
        $this->assertSame('#FF0000', $result->lines[0]->claimedColor?->toHex());
        $this->assertFalse($result->lines[0]->isLogo);
        $this->assertSame('anthropic', $result->provider);
        $this->assertSame('claude-x', $result->model);
    }

    #[Test]
    public function clampsAndDropsBadBoxes(): void
    {
        $result = $this->locator(['texts' => [
            self::line([100, 70, 500, 900]),
            self::line([50, 50, 10, 10]),
            self::line([5, 5, 6, 60]),
            self::line([1, 2, 3]),
            self::line([300, 300, 400, 400]),
        ]])->locate($this->payload());

        $this->assertCount(2, $result->lines);
        $this->assertEquals(new Box(100, 70, 120, 80), $result->lines[0]->box);
        $this->assertEquals(new Box(10, 10, 50, 50), $result->lines[1]->box);
    }

    #[Test]
    public function unparsableColourBecomesNull(): void
    {
        $result = $this->locator(['texts' => [self::line([10, 5, 60, 25], 'red')]])->locate($this->payload());

        $this->assertCount(1, $result->lines);
        $this->assertNull($result->lines[0]->claimedColor);
    }

    #[Test]
    public function keepsLinesWithEmptyText(): void
    {
        $result = $this->locator(['texts' => [self::line([10, 5, 60, 25], '#000000', '')]])->locate($this->payload());

        $this->assertCount(1, $result->lines);
    }

    /**
     * An answer of the wrong shape must not end up stored as "No text found".
     */
    #[Test]
    public function missingTextsKeyIsRejected(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionCode(1797261005);

        $this->locator([])->locate($this->payload());
    }

    #[Test]
    public function textsAsAStringAreRejected(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionCode(1797261005);

        $this->locator(['texts' => 'nope'])->locate($this->payload());
    }

    #[Test]
    public function textsThatAreNotAListAreRejected(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionCode(1797261005);

        $this->locator(['texts' => ['a' => self::line([1, 1, 20, 20])]])->locate($this->payload());
    }

    #[Test]
    public function malformedEntriesAreDroppedSilently(): void
    {
        $result = $this->locator(['texts' => [
            'string',
            ['text' => 5, 'bbox' => [1, 1, 20, 20], 'color' => '#000000', 'is_logo' => false],
            ['bbox' => [1, 1, 20, 20]],
            ['text' => 'ok', 'bbox' => [1, 1, 20, 20], 'color' => 7, 'is_logo' => 'yes'],
        ]])->locate($this->payload());

        $this->assertCount(1, $result->lines);
        $this->assertNull($result->lines[0]->claimedColor);
        $this->assertFalse($result->lines[0]->isLogo);
    }
}
