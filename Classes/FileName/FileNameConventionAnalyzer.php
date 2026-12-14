<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FileName;

use FGTCLB\A11yByDefault\Event\BeforeFileNameConventionConfigurationEvent;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Knows which file names say nothing about the image. Only the name without its extension is judged. Integrators
 * adjust the convention through {@see BeforeFileNameConventionConfigurationEvent}; without a dispatcher the
 * built-in convention applies.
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
     * A running number as operating systems and editors append it to a duplicate: `-1`, `_02`, ` (3)`, `.4`.
     */
    private const COUNTER_PATTERN = '(?:[\s._-]*\(?(\d{1,4})\)?)?';

    private ?BeforeFileNameConventionConfigurationEvent $configuration = null;

    public function __construct(
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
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

    private function isRandomHash(string $baseName): bool
    {
        return (bool)preg_match('/^[a-f0-9\-]{8,}$/i', $baseName);
    }

    private function isNumericOnly(string $baseName): bool
    {
        return (bool)preg_match('/^\d+$/', $baseName);
    }

    private function matchGeneric(string $baseName, BeforeFileNameConventionConfigurationEvent $configuration): ?FileNameConventionMatch
    {
        $normalized = mb_strtolower(trim($baseName));

        foreach ($configuration->getGenericWords() as $word) {
            if (preg_match('/^' . preg_quote($word, '/') . self::COUNTER_PATTERN . '$/u', $normalized, $parts) === 1) {
                return new FileNameConventionMatch(
                    FileNameConventionPattern::GENERIC,
                    isset($parts[1]) ? (int)$parts[1] : null,
                );
            }
        }

        foreach ($configuration->getGenericExpressions() as $expression) {
            if (@preg_match($expression, $baseName) === 1) {
                return new FileNameConventionMatch(FileNameConventionPattern::GENERIC);
            }
        }

        return null;
    }
}
