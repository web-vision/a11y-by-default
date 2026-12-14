<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Event;

/**
 * Lets a site package add word lists for further languages without changing this extension. Generic words apply to
 * the records of their language; languages without a list fall back to `default`. Redundant prefixes of every
 * language apply to all records.
 */
final class BeforeSuspiciousAltTextConfigurationEvent
{
    /**
     * @param array<string, list<string>> $genericWords keyed by ISO 639-1 code, plus 'default'
     * @param array<string, list<string>> $redundantPrefixes keyed by ISO 639-1 code, plus 'default'
     */
    public function __construct(
        private array $genericWords,
        private array $redundantPrefixes,
    ) {}

    /**
     * @return array<string, list<string>>
     */
    public function getGenericWords(): array
    {
        return $this->genericWords;
    }

    /**
     * @return array<string, list<string>>
     */
    public function getRedundantPrefixes(): array
    {
        return $this->redundantPrefixes;
    }

    /**
     * @param list<string> $words
     */
    public function addGenericWords(string $languageIsoCode, array $words): void
    {
        $this->genericWords[$languageIsoCode] = $this->merge($this->genericWords[$languageIsoCode] ?? [], $words);
    }

    /**
     * @param list<string> $prefixes
     */
    public function addRedundantPrefixes(string $languageIsoCode, array $prefixes): void
    {
        $this->redundantPrefixes[$languageIsoCode] = $this->merge($this->redundantPrefixes[$languageIsoCode] ?? [], $prefixes);
    }

    /**
     * @param list<string> $existing
     * @param list<string> $added
     * @return list<string>
     */
    private function merge(array $existing, array $added): array
    {
        $normalized = array_map(static fn(string $entry): string => mb_strtolower(trim($entry)), $added);

        return array_values(array_unique(array_filter(
            array_merge($existing, $normalized),
            static fn(string $entry): bool => $entry !== '',
        )));
    }
}
