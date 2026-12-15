<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\Service;

use FGTCLB\A11yByDefault\Service\IssueClassificationService;
use FGTCLB\A11yByDefault\Service\PageContentRecords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class IssueClassificationServiceTest extends UnitTestCase
{
    private IssueClassificationService $subject;

    /** @var ConnectionPool&MockObject */
    private ConnectionPool $connectionPoolMock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectionPoolMock = $this->createMock(ConnectionPool::class);
        $this->subject = new IssueClassificationService(
            new PageContentRecords($this->connectionPoolMock, new Context(), $this->createMock(SiteFinder::class)),
        );
    }

    #[Test]
    public function getClassificationRulesReturnsDeveloperRuleForADecorativeImageThatTheTemplateIgnores(): void
    {
        $rules = $this->subject->getClassificationRules();

        $this->assertArrayHasKey('a11y-img-decorative-ignored', $rules);
        $this->assertSame('developer', $rules['a11y-img-decorative-ignored']['responsibility']);
    }

    #[Test]
    public function getClassificationRulesReturnsEditorRuleWithDeveloperHintForAnEmptyAltOfAnUnmarkedImage(): void
    {
        $rules = $this->subject->getClassificationRules();

        $this->assertArrayHasKey('a11y-img-alt-empty-not-decorative', $rules);
        $this->assertSame('editor', $rules['a11y-img-alt-empty-not-decorative']['responsibility']);
        $this->assertArrayHasKey('developerHint', $rules['a11y-img-alt-empty-not-decorative']);
    }

    #[Test]
    public function getClassificationRulesReturnsPageLevelEditorRuleForPageHasHeadingOne(): void
    {
        $rules = $this->subject->getClassificationRules();

        $this->assertArrayHasKey('page-has-heading-one', $rules);
        $this->assertSame('editor', $rules['page-has-heading-one']['responsibility']);
        $this->assertTrue($rules['page-has-heading-one']['pageLevel'] ?? false);
    }

    /**
     * The responsibility of every rule the bundled axe-core runs. A rule of the editor needs a content element the
     * finding is assigned to; without one the finding stays with the developer.
     */
    #[Test]
    #[DataProvider('axeRuleProvider')]
    public function classifiesEveryRuleTheScanRuns(string $ruleId, string $responsibility): void
    {
        $rules = $this->subject->getClassificationRules();

        $this->assertArrayHasKey($ruleId, $rules);
        $this->assertSame($responsibility, $rules[$ruleId]['responsibility']);
    }

    public static function axeRuleProvider(): \Generator
    {
        yield 'image-alt' => [
            'ruleId' => 'image-alt',
            'responsibility' => 'editor',
        ];
        yield 'image-redundant-alt' => [
            'ruleId' => 'image-redundant-alt',
            'responsibility' => 'editor',
        ];
        yield 'area-alt' => [
            'ruleId' => 'area-alt',
            'responsibility' => 'editor',
        ];
        yield 'input-image-alt' => [
            'ruleId' => 'input-image-alt',
            'responsibility' => 'editor',
        ];
        yield 'heading-order' => [
            'ruleId' => 'heading-order',
            'responsibility' => 'editor',
        ];
        yield 'empty-heading' => [
            'ruleId' => 'empty-heading',
            'responsibility' => 'editor',
        ];
        yield 'link-name' => [
            'ruleId' => 'link-name',
            'responsibility' => 'editor',
        ];
        yield 'list' => [
            'ruleId' => 'list',
            'responsibility' => 'editor',
        ];
        yield 'listitem' => [
            'ruleId' => 'listitem',
            'responsibility' => 'editor',
        ];
        yield 'definition-list' => [
            'ruleId' => 'definition-list',
            'responsibility' => 'editor',
        ];
        yield 'empty-table-header' => [
            'ruleId' => 'empty-table-header',
            'responsibility' => 'editor',
        ];
        yield 'th-has-data-cells' => [
            'ruleId' => 'th-has-data-cells',
            'responsibility' => 'editor',
        ];
        yield 'table-duplicate-name' => [
            'ruleId' => 'table-duplicate-name',
            'responsibility' => 'editor',
        ];
        yield 'valid-lang' => [
            'ruleId' => 'valid-lang',
            'responsibility' => 'editor',
        ];
        yield 'frame-title' => [
            'ruleId' => 'frame-title',
            'responsibility' => 'editor',
        ];
        yield 'no-autoplay-audio' => [
            'ruleId' => 'no-autoplay-audio',
            'responsibility' => 'editor',
        ];
        yield 'aria-allowed-attr' => [
            'ruleId' => 'aria-allowed-attr',
            'responsibility' => 'developer',
        ];
        yield 'aria-allowed-role' => [
            'ruleId' => 'aria-allowed-role',
            'responsibility' => 'developer',
        ];
        yield 'aria-braille-equivalent' => [
            'ruleId' => 'aria-braille-equivalent',
            'responsibility' => 'developer',
        ];
        yield 'aria-command-name' => [
            'ruleId' => 'aria-command-name',
            'responsibility' => 'developer',
        ];
        yield 'aria-conditional-attr' => [
            'ruleId' => 'aria-conditional-attr',
            'responsibility' => 'developer',
        ];
        yield 'aria-deprecated-role' => [
            'ruleId' => 'aria-deprecated-role',
            'responsibility' => 'developer',
        ];
        yield 'aria-dialog-name' => [
            'ruleId' => 'aria-dialog-name',
            'responsibility' => 'developer',
        ];
        yield 'aria-hidden-body' => [
            'ruleId' => 'aria-hidden-body',
            'responsibility' => 'developer',
        ];
        yield 'aria-hidden-focus' => [
            'ruleId' => 'aria-hidden-focus',
            'responsibility' => 'developer',
        ];
        yield 'aria-input-field-name' => [
            'ruleId' => 'aria-input-field-name',
            'responsibility' => 'developer',
        ];
        yield 'aria-meter-name' => [
            'ruleId' => 'aria-meter-name',
            'responsibility' => 'developer',
        ];
        yield 'aria-progressbar-name' => [
            'ruleId' => 'aria-progressbar-name',
            'responsibility' => 'developer',
        ];
        yield 'aria-prohibited-attr' => [
            'ruleId' => 'aria-prohibited-attr',
            'responsibility' => 'developer',
        ];
        yield 'aria-required-attr' => [
            'ruleId' => 'aria-required-attr',
            'responsibility' => 'developer',
        ];
        yield 'aria-required-children' => [
            'ruleId' => 'aria-required-children',
            'responsibility' => 'developer',
        ];
        yield 'aria-required-parent' => [
            'ruleId' => 'aria-required-parent',
            'responsibility' => 'developer',
        ];
        yield 'aria-roles' => [
            'ruleId' => 'aria-roles',
            'responsibility' => 'developer',
        ];
        yield 'aria-tab-name' => [
            'ruleId' => 'aria-tab-name',
            'responsibility' => 'developer',
        ];
        yield 'aria-text' => [
            'ruleId' => 'aria-text',
            'responsibility' => 'developer',
        ];
        yield 'aria-toggle-field-name' => [
            'ruleId' => 'aria-toggle-field-name',
            'responsibility' => 'developer',
        ];
        yield 'aria-tooltip-name' => [
            'ruleId' => 'aria-tooltip-name',
            'responsibility' => 'developer',
        ];
        yield 'aria-treeitem-name' => [
            'ruleId' => 'aria-treeitem-name',
            'responsibility' => 'developer',
        ];
        yield 'aria-valid-attr-value' => [
            'ruleId' => 'aria-valid-attr-value',
            'responsibility' => 'developer',
        ];
        yield 'aria-valid-attr' => [
            'ruleId' => 'aria-valid-attr',
            'responsibility' => 'developer',
        ];
        yield 'presentation-role-conflict' => [
            'ruleId' => 'presentation-role-conflict',
            'responsibility' => 'developer',
        ];
        yield 'nested-interactive' => [
            'ruleId' => 'nested-interactive',
            'responsibility' => 'developer',
        ];
        yield 'tabindex' => [
            'ruleId' => 'tabindex',
            'responsibility' => 'developer',
        ];
        yield 'focus-order-semantics' => [
            'ruleId' => 'focus-order-semantics',
            'responsibility' => 'developer',
        ];
        yield 'button-name' => [
            'ruleId' => 'button-name',
            'responsibility' => 'developer',
        ];
        yield 'input-button-name' => [
            'ruleId' => 'input-button-name',
            'responsibility' => 'developer',
        ];
        yield 'label' => [
            'ruleId' => 'label',
            'responsibility' => 'developer',
        ];
        yield 'label-title-only' => [
            'ruleId' => 'label-title-only',
            'responsibility' => 'developer',
        ];
        yield 'select-name' => [
            'ruleId' => 'select-name',
            'responsibility' => 'developer',
        ];
        yield 'form-field-multiple-labels' => [
            'ruleId' => 'form-field-multiple-labels',
            'responsibility' => 'developer',
        ];
        yield 'autocomplete-valid' => [
            'ruleId' => 'autocomplete-valid',
            'responsibility' => 'developer',
        ];
        yield 'object-alt' => [
            'ruleId' => 'object-alt',
            'responsibility' => 'developer',
        ];
        yield 'svg-img-alt' => [
            'ruleId' => 'svg-img-alt',
            'responsibility' => 'developer',
        ];
        yield 'role-img-alt' => [
            'ruleId' => 'role-img-alt',
            'responsibility' => 'developer',
        ];
        yield 'summary-name' => [
            'ruleId' => 'summary-name',
            'responsibility' => 'developer',
        ];
        yield 'marquee' => [
            'ruleId' => 'marquee',
            'responsibility' => 'developer',
        ];
        yield 'blink' => [
            'ruleId' => 'blink',
            'responsibility' => 'developer',
        ];
        yield 'server-side-image-map' => [
            'ruleId' => 'server-side-image-map',
            'responsibility' => 'developer',
        ];
        yield 'frame-focusable-content' => [
            'ruleId' => 'frame-focusable-content',
            'responsibility' => 'developer',
        ];
        yield 'frame-title-unique' => [
            'ruleId' => 'frame-title-unique',
            'responsibility' => 'developer',
        ];
        yield 'dlitem' => [
            'ruleId' => 'dlitem',
            'responsibility' => 'developer',
        ];
        yield 'video-caption' => [
            'ruleId' => 'video-caption',
            'responsibility' => 'developer',
        ];
        yield 'audio-caption' => [
            'ruleId' => 'audio-caption',
            'responsibility' => 'developer',
        ];
        yield 'color-contrast' => [
            'ruleId' => 'color-contrast',
            'responsibility' => 'developer',
        ];
        yield 'link-in-text-block' => [
            'ruleId' => 'link-in-text-block',
            'responsibility' => 'developer',
        ];
        yield 'target-size' => [
            'ruleId' => 'target-size',
            'responsibility' => 'developer',
        ];
        yield 'avoid-inline-spacing' => [
            'ruleId' => 'avoid-inline-spacing',
            'responsibility' => 'developer',
        ];
        yield 'scrollable-region-focusable' => [
            'ruleId' => 'scrollable-region-focusable',
            'responsibility' => 'developer',
        ];
        yield 'td-headers-attr' => [
            'ruleId' => 'td-headers-attr',
            'responsibility' => 'developer',
        ];
        yield 'scope-attr-valid' => [
            'ruleId' => 'scope-attr-valid',
            'responsibility' => 'developer',
        ];
        yield 'document-title' => [
            'ruleId' => 'document-title',
            'responsibility' => 'developer',
        ];
        yield 'html-has-lang' => [
            'ruleId' => 'html-has-lang',
            'responsibility' => 'developer',
        ];
        yield 'html-lang-valid' => [
            'ruleId' => 'html-lang-valid',
            'responsibility' => 'developer',
        ];
        yield 'html-xml-lang-mismatch' => [
            'ruleId' => 'html-xml-lang-mismatch',
            'responsibility' => 'developer',
        ];
        yield 'meta-viewport' => [
            'ruleId' => 'meta-viewport',
            'responsibility' => 'developer',
        ];
        yield 'meta-viewport-large' => [
            'ruleId' => 'meta-viewport-large',
            'responsibility' => 'developer',
        ];
        yield 'meta-refresh' => [
            'ruleId' => 'meta-refresh',
            'responsibility' => 'developer',
        ];
        yield 'landmark-banner-is-top-level' => [
            'ruleId' => 'landmark-banner-is-top-level',
            'responsibility' => 'developer',
        ];
        yield 'landmark-contentinfo-is-top-level' => [
            'ruleId' => 'landmark-contentinfo-is-top-level',
            'responsibility' => 'developer',
        ];
        yield 'landmark-main-is-top-level' => [
            'ruleId' => 'landmark-main-is-top-level',
            'responsibility' => 'developer',
        ];
        yield 'landmark-no-duplicate-banner' => [
            'ruleId' => 'landmark-no-duplicate-banner',
            'responsibility' => 'developer',
        ];
        yield 'landmark-no-duplicate-contentinfo' => [
            'ruleId' => 'landmark-no-duplicate-contentinfo',
            'responsibility' => 'developer',
        ];
        yield 'landmark-no-duplicate-main' => [
            'ruleId' => 'landmark-no-duplicate-main',
            'responsibility' => 'developer',
        ];
        yield 'landmark-one-main' => [
            'ruleId' => 'landmark-one-main',
            'responsibility' => 'developer',
        ];
        yield 'landmark-unique' => [
            'ruleId' => 'landmark-unique',
            'responsibility' => 'developer',
        ];
        yield 'region' => [
            'ruleId' => 'region',
            'responsibility' => 'developer',
        ];
        yield 'bypass' => [
            'ruleId' => 'bypass',
            'responsibility' => 'developer',
        ];
        yield 'skip-link' => [
            'ruleId' => 'skip-link',
            'responsibility' => 'developer',
        ];
        yield 'accesskeys' => [
            'ruleId' => 'accesskeys',
            'responsibility' => 'developer',
        ];
        yield 'duplicate-id-aria' => [
            'ruleId' => 'duplicate-id-aria',
            'responsibility' => 'developer',
        ];
    }

    #[Test]
    public function getClassificationRulesIncludesHintForEveryRule(): void
    {
        $rules = $this->subject->getClassificationRules();

        foreach ($rules as $ruleId => $rule) {
            $this->assertArrayHasKey('hint', $rule, sprintf('Rule "%s" is missing a hint.', $ruleId));
            $this->assertNotEmpty($rule['hint'], sprintf('Rule "%s" has an empty hint.', $ruleId));
        }
    }

    #[Test]
    public function getClassificationRulesIncludesDeveloperHintForEveryEditorRuleBoundToContent(): void
    {
        $rules = $this->subject->getClassificationRules();

        foreach ($rules as $ruleId => $rule) {
            if ($rule['responsibility'] !== 'editor' || ($rule['pageLevel'] ?? false)) {
                continue;
            }
            $this->assertArrayHasKey('developerHint', $rule, sprintf('Editor rule "%s" is missing a developerHint.', $ruleId));
            $this->assertNotEmpty($rule['developerHint'] ?? '', sprintf('Editor rule "%s" has an empty developerHint.', $ruleId));
        }
    }

    #[Test]
    public function getClassificationRulesContainsOnlyValidResponsibilityValues(): void
    {
        $rules = $this->subject->getClassificationRules();

        foreach ($rules as $ruleId => $rule) {
            $this->assertContains(
                $rule['responsibility'],
                ['editor', 'developer'],
                sprintf('Rule "%s" has unexpected responsibility "%s".', $ruleId, $rule['responsibility'])
            );
        }
    }
}
