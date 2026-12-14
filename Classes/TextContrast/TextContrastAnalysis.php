<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast;

use FGTCLB\A11yByDefault\Exception\TextContrastResultCorruptException;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;

use Symfony\Component\DependencyInjection\Attribute\Exclude;
use TYPO3\CMS\Core\Resource\FileInterface;

#[Exclude]
final readonly class TextContrastAnalysis
{
    /**
     * @param list<TextLine> $lines
     */
    public function __construct(
        public int $fileUid,
        public string $sha1,
        public int $fileModificationTime,
        public CheckSeverity $severity,
        public string $provider,
        public string $model,
        public int $analyzedAt,
        public int $imageWidth,
        public int $imageHeight,
        public array $lines,
    ) {}

    /**
     * Storages without a hash cannot tell a changed file by content, so the
     * modification time has to stand in. The core documents getSha1() as
     * non-empty, but an empty hash is what such a storage returns in practice;
     * trim() keeps PHPStan from treating the documented type as certain.
     */
    public function isCurrentFor(FileInterface $file): bool
    {
        $sha1 = $file->getSha1();
        if (trim($sha1) !== '') {
            return $sha1 === $this->sha1;
        }

        return $file->getModificationTime() === $this->fileModificationTime;
    }

    /**
     * @return array{provider: string, model: string, analyzedAt: int, imageWidth: int, imageHeight: int, lines: list<array<string, mixed>>}
     */
    public function detailsToArray(): array
    {
        return [
            'provider' => $this->provider,
            'model' => $this->model,
            'analyzedAt' => $this->analyzedAt,
            'imageWidth' => $this->imageWidth,
            'imageHeight' => $this->imageHeight,
            'lines' => array_map(static fn(TextLine $line): array => $line->toArray(), $this->lines),
        ];
    }

    /**
     * Lines that cannot be restored are dropped; a corrupt row as a whole is
     * an error, so the caller can treat the stored result as missing.
     *
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $severity = is_string($row['severity'] ?? null) ? CheckSeverity::tryFrom($row['severity']) : null;
        $details = is_string($row['details'] ?? null) ? json_decode($row['details'], true) : null;
        if ($severity === null || !is_array($details)) {
            throw new TextContrastResultCorruptException('The stored text contrast result is corrupt.', 1797261004);
        }

        $lines = [];
        $storedLines = is_array($details['lines'] ?? null) ? $details['lines'] : [];
        foreach ($storedLines as $storedLine) {
            $line = is_array($storedLine) ? TextLine::fromArray($storedLine) : null;
            if ($line !== null) {
                $lines[] = $line;
            }
        }

        return new self(
            (int)($row['file_uid'] ?? 0),
            (string)($row['sha1'] ?? ''),
            (int)($row['file_mtime'] ?? 0),
            $severity,
            (string)($details['provider'] ?? ''),
            (string)($details['model'] ?? ''),
            (int)($details['analyzedAt'] ?? 0),
            (int)($details['imageWidth'] ?? 0),
            (int)($details['imageHeight'] ?? 0),
            $lines,
        );
    }

    /**
     * Only lines at the overall level count: an INFO result caused by an
     * unmeasurable line must not quote a passing ratio of another line.
     */
    public function weakestRatio(): ?float
    {
        $weakest = null;
        foreach ($this->lines as $line) {
            if ($line->isLogo || $line->measurement === null || $line->severity !== $this->severity) {
                continue;
            }
            $weakest = $weakest === null ? $line->measurement->worst : min($weakest, $line->measurement->worst);
        }

        return $weakest;
    }

    /**
     * The lines weakestRatio() speaks for. Unmeasurable lines have no ratio,
     * so they only count when no line at the overall level has one.
     */
    public function countAtOverallLevel(): int
    {
        $atLevel = array_filter(
            $this->lines,
            fn(TextLine $line): bool => !$line->isLogo && $line->severity === $this->severity,
        );
        $measured = array_filter($atLevel, static fn(TextLine $line): bool => $line->measurement !== null);

        return count($measured !== [] ? $measured : $atLevel);
    }
}
