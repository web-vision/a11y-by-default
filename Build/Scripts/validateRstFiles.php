#!/usr/bin/env php
<?php

declare(strict_types=1);

/*
 * This file is part of the TYPO3 extension "a11y_by_default".
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

require __DIR__ . '/../../.Build/vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
    die('Script must be called from command line.' . chr(10));
}

/**
 * Check the extension's ReST documentation for structural integrity.
 *
 * Adapted from TYPO3 core's Build/Scripts/validateRstFiles.php, which only
 * validates Changelog snippets, to cover the whole extension manual:
 *
 * - every .rst file below Documentation must have a properly framed title and
 *   carry a reference target right above that title which is unique across
 *   the whole manual;
 * - every core-style changelog entry below Documentation/Changelog (the
 *   Index.rst files excluded) must be named "<Type>-<number>-<Title>.rst",
 *   have a headline "<Type>: #<number> - <title>", the sections Description
 *   and Impact (plus Migration for a Breaking entry) and an ".. index::"
 *   directive.
 *
 * The core rule ".. include:: /Includes.rst.txt" is deliberately not checked:
 * the manual is rendered with render-guides (guides.xml), which ships the
 * text roles such as :php: itself, so the extension has no Includes.rst.txt.
 *
 * If problems are found, they are printed to stdout and the script exits
 * with exit code 1.
 *
 * Optional argument: -d <directory> (defaults to "Documentation")
 */
final class ValidateRstFiles
{
    /** @var array<string, string> */
    private array $messages = [];

    private bool $isError = false;

    /** @var list<string> */
    private array $seenLinkTargets = [];

    public function __construct(
        private readonly string $baseDir = 'Documentation',
    ) {}

    public function validate(): int
    {
        printf('Searching for rst files in %s%s', $this->baseDir, chr(10));

        $errorCount = 0;
        foreach ($this->findFiles() as $file) {
            $this->clearMessages();
            $this->validateContent($file->getContents());
            if ($this->isChangelogEntry($file)) {
                $this->validateChangelogEntry($file->getFilename(), $file->getContents());
            }

            if ($this->isError) {
                $errorCount++;
                $shortPath = ltrim(substr((string)$file, strlen($this->baseDir)), '/\\');
                printf('%s%s', $shortPath, chr(10));
                foreach ($this->messages as $title => $message) {
                    if ($message !== '') {
                        printf('  - %-11s %s%s', $title, $message, chr(10));
                    }
                }
            }
        }

        if ($errorCount > 0) {
            fwrite(STDERR, 'Found ' . $errorCount . ' rst file(s) with errors, see log above for details.' . chr(10));
            return 1;
        }

        return 0;
    }

    private function findFiles(): Finder
    {
        return (new Finder())
            ->files()
            ->in($this->baseDir)
            ->name('*.rst');
    }

    private function clearMessages(): void
    {
        $this->messages = [
            'title' => '',
            'linktarget' => '',
            'changelog' => '',
        ];
        $this->isError = false;
    }

    private function validateContent(string $fileContent): void
    {
        if (preg_match('#\={3,}\n.+\n\={3,}#', $fileContent) !== 1) {
            $this->setError('title', 'each document must have a title framed by lines of "=" above and below');
        }

        $this->validateLinkTarget($fileContent);
    }

    private function isChangelogEntry(SplFileInfo $file): bool
    {
        $path = str_replace('\\', '/', $file->getRelativePathname());

        return str_starts_with($path, 'Changelog/') && $file->getFilename() !== 'Index.rst';
    }

    private function validateChangelogEntry(string $fileName, string $fileContent): void
    {
        $type = '(Breaking|Feature|Deprecation|Important)';
        if (preg_match('#^' . $type . '-(\d+)-[A-Za-z0-9]+\.rst$#', $fileName, $nameMatches) !== 1) {
            $this->setError('changelog', 'file name must be "<Breaking|Feature|Deprecation|Important>-<number>-<CamelCaseTitle>.rst"');
            return;
        }

        $headline = '#^=+\n' . $type . ': \#(\d+) - .+\n=+$#m';
        if (preg_match($headline, $fileContent, $matches) !== 1) {
            $this->setError('changelog', 'headline must read "<Breaking|Feature|Deprecation|Important>: #<number> - <title>", framed by "=" lines');
            return;
        }
        if ($matches[1] !== $nameMatches[1] || $matches[2] !== $nameMatches[2]) {
            $this->setError('changelog', 'type and number of the headline must match the file name');
            return;
        }

        $sections = ['Description', 'Impact'];
        if ($matches[1] === 'Breaking') {
            $sections[] = 'Migration';
        }
        foreach ($sections as $section) {
            if (preg_match('#^' . $section . '\n[=\-~]{3,}$#m', $fileContent) !== 1) {
                $this->setError('changelog', 'missing section "' . $section . '"');
                return;
            }
        }

        if (preg_match('#^\.\.\s+index::\s+\S+#m', $fileContent) !== 1) {
            $this->setError('changelog', 'missing ".. index::" directive, add it at the end of the file');
        }
    }

    private function validateLinkTarget(string $fileContent): void
    {
        $result = preg_match('#\.\.\s+_([a-zA-Z0-9_-]+):\s*\={3,}\n.+\n\={3,}#', $fileContent, $matches);

        if ($result !== 1) {
            $this->setError(
                'linktarget',
                'each document must have a reference target (".. _some-label:") directly above its title',
            );
            return;
        }

        $linkTarget = $matches[1];
        if (in_array($linkTarget, $this->seenLinkTargets, true)) {
            $this->setError(
                'linktarget',
                'reference target "' . $linkTarget . '" is used by more than one document, targets must be unique across the whole manual',
            );
            return;
        }

        $this->seenLinkTargets[] = $linkTarget;
    }

    private function setError(string $type, string $message): void
    {
        $this->messages[$type] = $message;
        $this->isError = true;
    }
}

$options = getopt('d:');
$validator = new ValidateRstFiles(is_string($options['d'] ?? null) ? $options['d'] : 'Documentation');
exit($validator->validate());
