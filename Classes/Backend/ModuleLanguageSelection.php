<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend;

/**
 * The languages the accessibility module offers for a page and the one that is scanned.
 * The default language is always offered and is the fallback for every invalid selection.
 */
final readonly class ModuleLanguageSelection
{
    /**
     * @param non-empty-list<ModuleLanguage> $offered the default language first
     */
    public function __construct(
        public array $offered,
        public int $selectedId,
    ) {}

    /**
     * Resolves the requested language against the offered ones; anything else is the default language.
     *
     * @param non-empty-list<ModuleLanguage> $offered
     */
    public static function resolve(array $offered, int $requestedId): self
    {
        foreach ($offered as $language) {
            if ($language->id === $requestedId) {
                return new self($offered, $requestedId);
            }
        }

        return new self($offered, $offered[0]->id);
    }

    public function selected(): ModuleLanguage
    {
        foreach ($this->offered as $language) {
            if ($language->id === $this->selectedId) {
                return $language;
            }
        }

        return $this->offered[0];
    }

    public function hasChoice(): bool
    {
        return count($this->offered) > 1;
    }
}
