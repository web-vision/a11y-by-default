<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;

final readonly class PageCheckReport
{
    /**
     * @param list<PageCheckFinding> $findings non-OK results only
     * @param bool $hasImages whether the page had any image reference at all
     * @param bool $incomplete whether at least one check threw
     */
    public function __construct(
        public int $pageId,
        public array $findings,
        public bool $hasImages,
        public bool $incomplete,
    ) {}

    public function getStatus(): CheckSeverity
    {
        $status = CheckSeverity::OK;
        foreach ($this->findings as $finding) {
            if ($finding->result->severity->weight() > $status->weight()) {
                $status = $finding->result->severity;
            }
        }

        return $status;
    }

    public function getErrorCount(): int
    {
        return $this->countDistinct(CheckSeverity::ERROR);
    }

    public function getWarningCount(): int
    {
        return $this->countDistinct(CheckSeverity::WARNING);
    }

    public function getInfoCount(): int
    {
        return $this->countDistinct(CheckSeverity::INFO);
    }

    /**
     * @return array<int, list<PageCheckFinding>> keyed by sys_language_uid, ascending,
     *         "all languages" (-1) last
     */
    public function getFindingsByLanguage(): array
    {
        $groups = [];
        foreach ($this->findings as $finding) {
            $groups[$finding->reference->languageUid][] = $finding;
        }
        ksort($groups);
        if (isset($groups[-1])) {
            $allLanguages = $groups[-1];
            unset($groups[-1]);
            $groups[-1] = $allLanguages;
        }

        return $groups;
    }

    /**
     * @param \Closure(int): bool $isAccessible receives the sys_language_uid
     */
    public function withLanguagesFilteredBy(\Closure $isAccessible): self
    {
        return $this->withReferencesFilteredBy(
            static fn(CollectedReference $reference): bool => $isAccessible($reference->languageUid),
        );
    }

    /**
     * @param \Closure(CollectedReference): bool $isKept
     */
    public function withReferencesFilteredBy(\Closure $isKept): self
    {
        return new self(
            $this->pageId,
            array_values(array_filter(
                $this->findings,
                static fn(PageCheckFinding $finding): bool => $isKept($finding->reference),
            )),
            $this->hasImages,
            $this->incomplete,
        );
    }

    /**
     * A FILE-scope finding (e.g. the file name) is shown at every use of the file,
     * but it is one problem: it counts once per file and check.
     */
    private function countDistinct(CheckSeverity $severity): int
    {
        $keys = [];
        foreach ($this->findings as $finding) {
            $result = $finding->result;
            if ($result->severity !== $severity) {
                continue;
            }
            $keys[] = $result->scope === CheckScope::FILE
                ? 'file:' . $result->fileUid . ':' . $result->checkIdentifier
                : 'reference:' . $result->fileReferenceUid . ':' . $result->checkIdentifier;
        }

        return count(array_unique($keys));
    }
}
