<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\Language;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The XLIFF integrity check only validates the structure of a label file; it
 * does not notice a German file that lacks a label of its English source.
 */
final class GermanLabelFilesTest extends TestCase
{
    private const LANGUAGE_DIRECTORY = __DIR__ . '/../../../Resources/Private/Language/';

    /**
     * @return iterable<string, array{string}>
     */
    public static function germanLabelFileProvider(): iterable
    {
        $files = glob(self::LANGUAGE_DIRECTORY . 'de.*.xlf');
        foreach ($files === false ? [] : $files as $file) {
            yield basename($file) => [basename($file)];
        }
    }

    #[Test]
    public function everyEnglishLabelFileHasAGermanCounterpart(): void
    {
        $missing = [];
        $files = glob(self::LANGUAGE_DIRECTORY . '*.xlf');
        foreach ($files === false ? [] : $files as $file) {
            $name = basename($file);
            if (preg_match('/^[a-z]{2}(_[A-Za-z_]+)?\./', $name) === 1) {
                continue;
            }
            if (!is_file(self::LANGUAGE_DIRECTORY . 'de.' . $name)) {
                $missing[] = $name;
            }
        }

        $this->assertSame([], $missing, 'English label files without a German counterpart');
    }

    #[Test]
    #[DataProvider('germanLabelFileProvider')]
    public function germanFileHasExactlyTheUnitsOfItsEnglishSource(string $germanFile): void
    {
        $englishFile = substr($germanFile, 3);
        $this->assertFileExists(self::LANGUAGE_DIRECTORY . $englishFile, 'English source of ' . $germanFile);

        $english = $this->readUnits($englishFile);
        $german = $this->readUnits($germanFile);

        $this->assertSame(
            [],
            array_values(array_diff(array_keys($english), array_keys($german))),
            $germanFile . ' lacks units of ' . $englishFile,
        );
        $this->assertSame(
            [],
            array_values(array_diff(array_keys($german), array_keys($english))),
            $germanFile . ' has units unknown to ' . $englishFile,
        );
    }

    #[Test]
    #[DataProvider('germanLabelFileProvider')]
    public function germanUnitsAreTranslatedFromTheCurrentEnglishText(string $germanFile): void
    {
        $english = $this->readUnits(substr($germanFile, 3));
        $german = $this->readUnits($germanFile);

        $untranslated = [];
        $outdated = [];
        foreach ($german as $id => $unit) {
            if ($unit['target'] === '') {
                $untranslated[] = $id;
            }
            if (isset($english[$id]) && $english[$id]['source'] !== $unit['source']) {
                $outdated[] = $id;
            }
        }

        $this->assertSame([], $untranslated, $germanFile . ' has empty targets');
        $this->assertSame([], $outdated, $germanFile . ' carries an outdated source text');
    }

    /**
     * @return array<string, array{source: string, target: string}>
     */
    private function readUnits(string $file): array
    {
        $document = new \DOMDocument();
        $this->assertTrue($document->load(self::LANGUAGE_DIRECTORY . $file), $file . ' is not well-formed');
        $xpath = new \DOMXPath($document);

        $units = [];
        foreach ($xpath->query('//*[local-name()="trans-unit" or local-name()="unit"]') ?: [] as $unit) {
            if (!$unit instanceof \DOMElement) {
                continue;
            }
            $units[$unit->getAttribute('id')] = [
                'source' => $this->text($xpath, $unit, 'source'),
                'target' => $this->text($xpath, $unit, 'target'),
            ];
        }

        return $units;
    }

    private function text(\DOMXPath $xpath, \DOMElement $unit, string $element): string
    {
        $nodes = $xpath->query('.//*[local-name()="' . $element . '"]', $unit);

        $node = $nodes !== false ? $nodes->item(0) : null;

        return $node instanceof \DOMElement ? trim($node->textContent) : '';
    }
}
