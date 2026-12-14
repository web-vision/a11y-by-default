<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FileName;

use FGTCLB\A11yByDefault\Event\BeforeFileNameConventionConfigurationEvent;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Knows which file names say nothing about the image. Only the name without its extension is judged. Integrators
 * adjust the convention through {@see BeforeFileNameConventionConfigurationEvent}; without a dispatcher the
 * built-in convention applies, and without a transliterator names are compared as they are.
 */
final class FileNameConventionAnalyzer
{
    private const GENERIC_NAMES = [
        'image',
        'img',
        'picture',
        'pic',
        'photo',
        'foto',
        'bild',
        'screenshot',
        'bildschirmfoto',
        'untitled',
        'unbenannt',
        'grafik',
        'graphic',
        'background',
        'hintergrund',
        'banner',
        'header',
        'thumbnail',
        'thumb',
    ];

    /**
     * A running number as operating systems and editors append it to a duplicate: `-1`, `_02`, ` (3)`, `.4`. Trailing
     * separators are tolerated because FAL stores `Foto (3).jpg` as `Foto__3_.jpg`.
     */
    private const COUNTER_PATTERN = '(?:[\s._-]*\(?(\d{1,4})\)?[\s._-]*)?';

    private ?BeforeFileNameConventionConfigurationEvent $configuration = null;

    public function __construct(
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
        private readonly ?FileNameTransliteratorInterface $transliterator = null,
    ) {}

    public function analyze(string $fileName): ?FileNameConventionPattern
    {
        return $this->match($fileName)?->pattern;
    }

    public function match(string $fileName): ?FileNameConventionMatch
    {
        $baseName = pathinfo($fileName, PATHINFO_FILENAME);
        $configuration = $this->configuration();
        $disabled = $configuration->getDisabledPatterns();

        $checks = [
            [FileNameConventionPattern::CAMERA, fn(): bool => $this->isCameraGenerated($baseName)],
            [FileNameConventionPattern::NUMERIC, fn(): bool => $this->isNumericOnly($baseName)],
            [FileNameConventionPattern::DATE, fn(): bool => $this->isDate($baseName)],
            [FileNameConventionPattern::HASH, fn(): bool => $this->isRandomHash($baseName)],
        ];
        foreach ($checks as [$pattern, $isMatch]) {
            if (!in_array($pattern, $disabled, true) && $isMatch()) {
                return new FileNameConventionMatch($pattern);
            }
        }

        if (in_array(FileNameConventionPattern::GENERIC, $disabled, true)) {
            return null;
        }

        return $this->matchGeneric($baseName, $configuration);
    }

    private function configuration(): BeforeFileNameConventionConfigurationEvent
    {
        if ($this->configuration !== null) {
            return $this->configuration;
        }

        $event = new BeforeFileNameConventionConfigurationEvent(self::GENERIC_NAMES);
        if ($this->eventDispatcher !== null) {
            /** @var BeforeFileNameConventionConfigurationEvent $event */
            $event = $this->eventDispatcher->dispatch($event);
        }

        return $this->configuration = $event;
    }

    private function isCameraGenerated(string $baseName): bool
    {
        if (preg_match('/^(IMG|DSC[FN]?|DCIM|MVI|MOV|VID|WP_|GOPR|GP|SAM_|P\d{2,})[\W_]?\d+$/i', $baseName)) {
            return true;
        }

        if (preg_match('/^\d{8}[\W_]\d{4,6}$/', $baseName)) {
            return true;
        }

        return false;
    }

    /**
     * `2024-05-12`, `2024_05_12`, `12.05.2024`, `12-05-2024`; the day and the month are range checked.
     */
    private function isDate(string $baseName): bool
    {
        if (preg_match('/^(\d{4})([-_.])(\d{2})\2(\d{2})$/', $baseName, $parts) === 1) {
            return $this->isCalendarDate((int)$parts[1], (int)$parts[3], (int)$parts[4]);
        }

        if (preg_match('/^(\d{2})([-_.])(\d{2})\2(\d{4})$/', $baseName, $parts) === 1) {
            return $this->isCalendarDate((int)$parts[4], (int)$parts[3], (int)$parts[1]);
        }

        return false;
    }

    private function isCalendarDate(int $year, int $month, int $day): bool
    {
        return checkdate($month, $day, $year);
    }

    /**
     * At least one hex letter and one digit, so plain numbers and dates are never reported as a hash.
     */
    private function isRandomHash(string $baseName): bool
    {
        return (bool)preg_match('/^(?=.*[a-f])(?=.*\d)[a-f0-9-]{8,}$/i', $baseName);
    }

    private function isNumericOnly(string $baseName): bool
    {
        return (bool)preg_match('/^\d+$/', $baseName);
    }

    private function matchGeneric(string $baseName, BeforeFileNameConventionConfigurationEvent $configuration): ?FileNameConventionMatch
    {
        // A camera name stays a camera name, also when that pattern is disabled: `img` is a generic word as well.
        if ($this->isCameraGenerated($baseName)) {
            return null;
        }

        $normalized = mb_strtolower(trim($baseName));
        $transliterated = mb_strtolower($this->transliterate($normalized));

        foreach ($configuration->getGenericWords() as $word) {
            $candidates = [[$word, $normalized], [mb_strtolower($this->transliterate($word)), $transliterated]];
            foreach ($candidates as [$candidateWord, $candidateName]) {
                if (preg_match('/^' . preg_quote($candidateWord, '/') . self::COUNTER_PATTERN . '$/u', $candidateName, $parts) === 1) {
                    return new FileNameConventionMatch(
                        FileNameConventionPattern::GENERIC,
                        isset($parts[1]) ? (int)$parts[1] : null,
                    );
                }
            }
        }

        foreach ($configuration->getGenericExpressions() as $expression) {
            if (preg_match($expression, $baseName) === 1) {
                return new FileNameConventionMatch(FileNameConventionPattern::GENERIC);
            }
        }

        return null;
    }

    /**
     * The way FAL stores a name when `UTF8filesystem` is off: `Übersicht` becomes `Uebersicht`.
     */
    private function transliterate(string $value): string
    {
        if ($this->transliterator === null || preg_match('/[^\x00-\x7F]/', $value) !== 1) {
            return $value;
        }

        return $this->transliterator->transliterate($value);
    }
}
