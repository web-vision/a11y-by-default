<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Event;

use FGTCLB\A11yByDefault\Exception\InvalidFileNameExpressionException;
use FGTCLB\A11yByDefault\FileName\FileNameConventionPattern;

/**
 * Lets an integrator adjust which file names count as not descriptive. Dispatched once per request, when the
 * convention is first needed. It applies to the file name check, the upload and rename messages and the camera
 * heuristic of the alt text check alike.
 *
 * The convention knows five built-in patterns: camera, numeric, date, hash and generic. A pattern can be switched
 * off, and the generic pattern can be extended or replaced by words (a running number behind a word is tolerated)
 * and regular expressions. An expression that PHP cannot compile (missing delimiter, unbalanced bracket) is
 * rejected with an {@see InvalidFileNameExpressionException} the moment it is handed in.
 */
final class BeforeFileNameConventionConfigurationEvent
{
    /**
     * @param list<string> $genericWords lower case words, a running number behind them is tolerated
     * @param list<string> $genericExpressions regular expressions, with delimiters, searched in the file name without extension, anchor them yourself
     * @param list<FileNameConventionPattern> $disabledPatterns
     */
    public function __construct(
        private array $genericWords,
        private array $genericExpressions = [],
        private array $disabledPatterns = [],
    ) {}

    /**
     * @return list<string>
     */
    public function getGenericWords(): array
    {
        return $this->genericWords;
    }

    /**
     * @param list<string> $words
     */
    public function setGenericWords(array $words): void
    {
        $this->genericWords = $this->normalize($words);
    }

    /**
     * @param list<string> $words
     */
    public function addGenericWords(array $words): void
    {
        $this->genericWords = array_values(array_unique(array_merge($this->genericWords, $this->normalize($words))));
    }

    /**
     * @return list<string>
     */
    public function getGenericExpressions(): array
    {
        return $this->genericExpressions;
    }

    /**
     * @param list<string> $expressions
     * @throws InvalidFileNameExpressionException
     */
    public function setGenericExpressions(array $expressions): void
    {
        array_walk($expressions, $this->assertValidExpression(...));
        $this->genericExpressions = array_values(array_unique($expressions));
    }

    /**
     * @throws InvalidFileNameExpressionException
     */
    public function addGenericExpression(string $expression): void
    {
        $this->assertValidExpression($expression);
        $this->genericExpressions = array_values(array_unique([...$this->genericExpressions, $expression]));
    }

    /**
     * @return list<FileNameConventionPattern>
     */
    public function getDisabledPatterns(): array
    {
        return $this->disabledPatterns;
    }

    public function disablePattern(FileNameConventionPattern $pattern): void
    {
        if (!in_array($pattern, $this->disabledPatterns, true)) {
            $this->disabledPatterns[] = $pattern;
        }
    }

    public function enablePattern(FileNameConventionPattern $pattern): void
    {
        $this->disabledPatterns = array_values(array_filter(
            $this->disabledPatterns,
            static fn(FileNameConventionPattern $disabled): bool => $disabled !== $pattern,
        ));
    }

    private function assertValidExpression(string $expression): void
    {
        set_error_handler(static fn(): bool => true);
        try {
            $isValid = preg_match($expression, '') !== false;
        } finally {
            restore_error_handler();
        }
        if (!$isValid) {
            throw new InvalidFileNameExpressionException(
                sprintf('The file name expression "%s" is not a valid regular expression.', $expression),
                1797256260,
            );
        }
    }

    /**
     * @param list<string> $words
     * @return list<string>
     */
    private function normalize(array $words): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn(string $word): string => mb_strtolower(trim($word)), $words),
            static fn(string $word): bool => $word !== '',
        )));
    }
}
