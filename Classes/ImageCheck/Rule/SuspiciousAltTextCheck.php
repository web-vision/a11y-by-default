<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\Rule;

use FGTCLB\A11yByDefault\FileName\FileNameConventionAnalyzer;
use FGTCLB\A11yByDefault\FileName\FileNameConventionPattern;
use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\Subject\FileReferenceSubject;

/**
 * An alt text that is present but says nothing. All four heuristics are evaluated independently and every hit is
 * reported, none takes precedence. Built by {@see SuspiciousAltTextCheckFactory}; the word lists come in as plain
 * arrays so the check stays testable without TYPO3 configuration.
 *
 * The file name heuristic always runs, whatever the switch of the file name check says: it judges the alt text.
 */
final class SuspiciousAltTextCheck extends AbstractAltTextCheck
{
    public const PATTERN_FILENAME = 'filename';
    public const PATTERN_GENERIC = 'generic';
    public const PATTERN_REDUNDANT_PREFIX = 'redundant-prefix';
    public const PATTERN_TOO_SHORT = 'too-short';

    private const IMAGE_EXTENSION_PATTERN = '/\.(jpe?g|png|gif|webp|avif|svg|tiff?|bmp|heic)\b/i';

    /**
     * @param array<string, list<string>> $genericWords lower-case, keyed by ISO 639-1 code plus 'default'
     * @param array<string, list<string>> $redundantPrefixes lower-case, keyed by ISO 639-1 code plus 'default', all
     *        applied to every record
     */
    public function __construct(
        private readonly FileNameConventionAnalyzer $analyzer,
        private readonly array $genericWords,
        private readonly array $redundantPrefixes,
        private readonly int $minLength,
    ) {}

    public function getIdentifier(): string
    {
        return 'suspicious-alt-text';
    }

    protected function checkAltText(FileReferenceSubject $subject): CheckResult
    {
        $altText = $subject->getEffectiveText('alternative');
        if ($altText === '') {
            return $this->ok($subject);
        }

        $normalized = mb_strtolower($altText);
        $language = $subject->getLanguageIsoCode();
        $patterns = [];
        $details = [];

        $fileBaseName = pathinfo($subject->getFile()->getName(), PATHINFO_FILENAME);
        if ($this->looksLikeFileName($altText, $fileBaseName)) {
            $patterns[] = self::PATTERN_FILENAME;
        }

        if (in_array(rtrim($normalized, ' .,:;!?'), $this->listFor($this->genericWords, $language), true)) {
            $patterns[] = self::PATTERN_GENERIC;
        }

        $prefix = $this->matchingPrefix($normalized, $this->allPrefixes());
        if ($prefix !== null) {
            $patterns[] = self::PATTERN_REDUNDANT_PREFIX;
            $details['prefix'] = $prefix;
        }

        if (mb_strlen((string)preg_replace('/\s+/u', ' ', $altText)) < $this->minLength) {
            $patterns[] = self::PATTERN_TOO_SHORT;
        }

        if ($patterns === []) {
            return $this->ok($subject);
        }

        return $this->result(
            $subject,
            CheckSeverity::WARNING,
            'Alt text is not meaningful.',
            ['patterns' => $patterns] + $details,
        );
    }

    private function looksLikeFileName(string $altText, string $fileBaseName): bool
    {
        if (preg_match(self::IMAGE_EXTENSION_PATTERN, $altText) === 1) {
            return true;
        }

        if (mb_strtolower($altText) === mb_strtolower($fileBaseName)) {
            return true;
        }

        // The analyzer works on file names; running it on prose ("Dr. Müller at
        // the summit") would let pathinfo() cut at the first dot. File names
        // practically never contain whitespace, real alt texts almost always do.
        if (preg_match('/\s/', $altText) === 1) {
            return false;
        }

        // The analyzer's GENERIC pattern ("image", "foto", ...) is heuristic 2's
        // job, language-aware there; counting it here too would report every
        // generic word twice.
        $pattern = $this->analyzer->analyze($altText);

        return $pattern !== null && $pattern !== FileNameConventionPattern::GENERIC;
    }

    /**
     * @param array<string, list<string>> $lists
     * @return list<string>
     */
    private function listFor(array $lists, ?string $language): array
    {
        return $lists[$language ?? 'default'] ?? $lists['default'] ?? [];
    }

    /**
     * The introductions of every language, longest first, so the details name the most specific one. A text may
     * start with an introduction in another language than the record's, e.g. "Photo: ..." on a German page.
     *
     * @return list<string>
     */
    private function allPrefixes(): array
    {
        $prefixes = array_values(array_unique(array_merge([], ...array_values($this->redundantPrefixes))));
        usort($prefixes, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));

        return $prefixes;
    }

    /**
     * A prefix only counts as a whole word: "abbildung" must not hit
     * "Abbildungsverzeichnis", "image of" must not hit "Image office". A prefix
     * that already ends in punctuation ("grafik:") carries its own boundary.
     *
     * @param list<string> $prefixes
     */
    private function matchingPrefix(string $normalizedAltText, array $prefixes): ?string
    {
        foreach ($prefixes as $prefix) {
            if ($prefix === '' || !str_starts_with($normalizedAltText, $prefix)) {
                continue;
            }
            if (preg_match('/\p{P}$/u', $prefix) === 1) {
                return $prefix;
            }
            $rest = substr($normalizedAltText, strlen($prefix));
            if ($rest === '' || preg_match('/^[\s\p{P}]/u', $rest) === 1) {
                return $prefix;
            }
        }

        return null;
    }
}
