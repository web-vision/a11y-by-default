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

namespace FGTCLB\A11yByDefault\Tests\Acceptance\Support\Helper;

use Codeception\Module;
use Codeception\Module\WebDriver;
use PHPUnit\Framework\Assert;

/**
 * Runs axe-core inside the backend page under test, so the extension checks its
 * own surfaces with the same engine it ships to its users.
 *
 * Usage in a Cest, after the page under test has loaded (and after switching
 * into the module iframe, if the surface lives in one):
 *
 *     $I->runAxe('#a11y-app');
 *     $I->runAxe('#a11y-app', allowedViolations: ['color-contrast' => 'tracked in #123']);
 *
 * The step fails on every violation. An allowed rule needs a reason, which
 * shows up in the output of the run, so the allow-list is a visible to-do list
 * and shrinks to nothing instead of being forgotten.
 *
 * The axe-core file is the one the extension bundles for its scan, never a
 * second copy.
 */
final class Axe extends Module
{
    private const AXE_PATH = '/../../../../Resources/Public/JavaScript/Vendor/axe.min.js';

    /**
     * WCAG 2.2 AA, the bar plan 4.7 sets for every surface of the extension.
     *
     * @var list<string>
     */
    private const DEFAULT_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'];

    /**
     * Run axe-core on the elements matching the CSS selector and fail on violations.
     *
     * @param string $selector CSS selector of the surface to check, the whole body by default
     * @param array<string, string> $allowedViolations axe rule id => reason why it is tolerated for now
     * @param list<string>|null $tags axe rule tags to run, WCAG 2.2 AA and best practices by default
     * @param list<string> $exclude CSS selectors of parts inside the surface that belong to the core and are skipped
     */
    public function runAxe(
        string $selector = 'body',
        array $allowedViolations = [],
        ?array $tags = null,
        array $exclude = [],
    ): void {
        $violations = $this->collectViolations($selector, $tags ?? self::DEFAULT_TAGS, $exclude);

        $tolerated = [];
        $failures = [];
        foreach ($violations as $violation) {
            $ruleId = (string)$violation['id'];
            if (isset($allowedViolations[$ruleId])) {
                $tolerated[] = $ruleId . ' (' . $allowedViolations[$ruleId] . ')';
                continue;
            }
            $failures[] = $this->describeViolation($violation);
        }

        if ($tolerated !== []) {
            $this->debugSection('axe tolerated', implode('; ', $tolerated));
        }
        Assert::assertSame(
            [],
            $failures,
            sprintf("axe-core found violations in \"%s\":\n%s", $selector, implode("\n", $failures)),
        );
    }

    /**
     * @param list<string> $tags
     * @param list<string> $exclude
     * @return list<array<string, mixed>>
     */
    private function collectViolations(string $selector, array $tags, array $exclude): array
    {
        $webDriver = $this->getWebDriver();
        $source = file_get_contents(__DIR__ . self::AXE_PATH);
        if ($source === false) {
            throw new \RuntimeException('The bundled axe.min.js was not found, build path: ' . self::AXE_PATH, 1797252401);
        }

        $driver = $webDriver->webDriver;
        if ($driver === null) {
            throw new \RuntimeException('The WebDriver session is not started.', 1797252402);
        }

        // Defines window.axe in the frame the driver currently looks at.
        $driver->executeScript($source);

        $result = $driver->executeAsyncScript(
            'const done = arguments[arguments.length - 1];'
            . 'axe.run({ include: [[arguments[0]]], exclude: arguments[2].map((selector) => [selector]) },'
            . ' { runOnly: { type: "tag", values: arguments[1] } })'
            . '.then((results) => done({ violations: results.violations.map((violation) => ({'
            . ' id: violation.id, impact: violation.impact, help: violation.help,'
            . ' nodes: violation.nodes.map((node) => ({ target: node.target.join(" "), html: node.html })) })) }))'
            . '.catch((error) => done({ error: String(error) }));',
            [$selector, $tags, $exclude],
        );

        if (!is_array($result) || isset($result['error'])) {
            throw new \RuntimeException('axe-core could not run: ' . json_encode($result), 1797252403);
        }

        return $result['violations'];
    }

    /**
     * @param array<string, mixed> $violation
     */
    private function describeViolation(array $violation): string
    {
        $targets = [];
        foreach ($violation['nodes'] as $node) {
            $targets[] = $node['target'];
        }

        return sprintf(
            '- %s (%s): %s [%s]',
            $violation['id'],
            $violation['impact'] ?? 'unknown impact',
            $violation['help'],
            implode(' | ', $targets),
        );
    }

    private function getWebDriver(): WebDriver
    {
        $webDriver = $this->getModule('WebDriver');
        if (!$webDriver instanceof WebDriver) {
            throw new \RuntimeException('The module WebDriver is required.', 1797252404);
        }

        return $webDriver;
    }
}
