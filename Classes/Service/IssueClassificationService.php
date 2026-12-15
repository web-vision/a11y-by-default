<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Service;

final class IssueClassificationService
{
    private const CLASSIFICATION_RULES = [
        'image-alt' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.image-alt', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.image-alt.developer'],
        'input-image-alt' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.input-image-alt', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.input-image-alt.developer'],
        'a11y-redundant-img-title' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.a11y-redundant-img-title', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.a11y-redundant-img-title.developer'],
        'a11y-img-alt-too-short' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.a11y-img-alt-too-short', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.a11y-img-alt-too-short.developer'],
        'a11y-img-alt-redundant-prefix' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.a11y-img-alt-redundant-prefix', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.a11y-img-alt-redundant-prefix.developer'],
        'a11y-img-alt-filename' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.a11y-img-alt-filename', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.a11y-img-alt-filename.developer'],
        'area-alt' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.area-alt', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.area-alt.developer'],
        'heading-order' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.heading-order', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.heading-order.developer'],
        // A missing h1 is reported on the html element, so no content element can match it; the editor still sets the level.
        'page-has-heading-one' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.page-has-heading-one', 'pageLevel' => true],
        'empty-heading' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.empty-heading.editor', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.empty-heading'],
        'link-name' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.link-name.editor', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.link-name.developer'],
        'image-redundant-alt' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.image-redundant-alt', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.image-redundant-alt.developer'],
        'list' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.list', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.list.developer'],
        'listitem' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.listitem', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.listitem.developer'],
        'definition-list' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.definition-list', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.definition-list.developer'],
        'empty-table-header' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.empty-table-header', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.empty-table-header.developer'],
        'th-has-data-cells' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.th-has-data-cells', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.th-has-data-cells.developer'],
        'table-duplicate-name' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.table-duplicate-name', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.table-duplicate-name.developer'],
        'valid-lang' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.valid-lang', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.valid-lang.developer'],
        'frame-title' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.frame-title.editor', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.frame-title'],
        'no-autoplay-audio' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.no-autoplay-audio', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.no-autoplay-audio.developer'],
        // The rich text editor removes roles, ARIA attributes and tabindex when the text is saved.
        'aria-allowed-attr' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-allowed-role' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-braille-equivalent' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-command-name' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-conditional-attr' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-deprecated-role' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-dialog-name' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-hidden-body' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-hidden-focus' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-input-field-name' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-meter-name' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-progressbar-name' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-prohibited-attr' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-required-attr' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-required-children' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-required-parent' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-roles' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-tab-name' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-text' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-toggle-field-name' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-tooltip-name' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-treeitem-name' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-valid-attr-value' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'aria-valid-attr' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'presentation-role-conflict' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'nested-interactive' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'tabindex' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        'focus-order-semantics' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.aria'],
        // The rich text editor masks form elements and the elements below, so they come from templates.
        'button-name' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.form'],
        'input-button-name' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.form'],
        'label' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.form'],
        'label-title-only' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.form'],
        'select-name' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.form'],
        'form-field-multiple-labels' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.form'],
        'autocomplete-valid' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.form'],
        'object-alt' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.element'],
        'svg-img-alt' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.element'],
        'role-img-alt' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.element'],
        'summary-name' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.element'],
        'marquee' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.element'],
        'blink' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.element'],
        'server-side-image-map' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.element'],
        'frame-focusable-content' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.element'],
        'frame-title-unique' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.element'],
        'dlitem' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.element'],
        'video-caption' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.media-caption'],
        'audio-caption' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.media-caption'],
        'color-contrast' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.color-contrast'],
        'link-in-text-block' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.css'],
        'target-size' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.css'],
        'avoid-inline-spacing' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.css'],
        'scrollable-region-focusable' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.scrollable-region-focusable'],
        'td-headers-attr' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.table-template'],
        'scope-attr-valid' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.table-template'],
        'html-has-lang' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.html-has-lang'],
        'html-lang-valid' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.html-lang-valid'],
        'meta-viewport' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.meta-viewport'],
        'document-title' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.page-template'],
        'html-xml-lang-mismatch' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.page-template'],
        'meta-viewport-large' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.page-template'],
        'meta-refresh' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.page-template'],
        'landmark-one-main' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.landmark-one-main'],
        'region' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.region'],
        'bypass' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.bypass'],
        'landmark-banner-is-top-level' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.landmarks'],
        'landmark-contentinfo-is-top-level' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.landmarks'],
        'landmark-main-is-top-level' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.landmarks'],
        'landmark-no-duplicate-banner' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.landmarks'],
        'landmark-no-duplicate-contentinfo' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.landmarks'],
        'landmark-no-duplicate-main' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.landmarks'],
        'landmark-unique' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.landmarks'],
        'skip-link' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.landmarks'],
        'accesskeys' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.template'],
        'duplicate-id-aria' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.developer.template'],
        // Decorative images
        'a11y-img-decorative-ignored' => ['responsibility' => 'developer', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_decorative_scan.xlf:hint.a11y-img-decorative-ignored'],
        'a11y-img-alt-empty-not-decorative' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_decorative_scan.xlf:hint.a11y-img-alt-empty-not-decorative', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_decorative_scan.xlf:hint.a11y-img-alt-empty-not-decorative.developer'],
        // End decorative images
        // >>> a11y_by_default: image checks
        'image-check/missing-alt-text' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_imagecheck.xlf:issue.hint.editor', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_imagecheck.xlf:issue.hint.editor'],
        'image-check/redundant-alt-title' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_imagecheck.xlf:issue.hint.editor', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_imagecheck.xlf:issue.hint.editor'],
        'image-check/suspicious-alt-text' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_imagecheck.xlf:issue.hint.editor', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_imagecheck.xlf:issue.hint.editor'],
        'image-check/file-name-convention' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_imagecheck.xlf:issue.hint.file', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_imagecheck.xlf:issue.hint.file'],
        'image-check/incomplete' => ['responsibility' => 'editor', 'hint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_imagecheck.xlf:issue.hint.incomplete', 'developerHint' => 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_imagecheck.xlf:issue.hint.incomplete'],
        // <<< a11y_by_default: image checks
    ];

    public function __construct(
        private readonly PageContentRecords $pageContentRecords,
    ) {}

    /**
     * @return array<string, array{responsibility: string, hint: string, developerHint?: string, pageLevel?: bool}>
     */
    public function getClassificationRules(): array
    {
        return self::CLASSIFICATION_RULES;
    }

    /**
     * The content elements the rendered page of one language shows, see {@see PageContentRecords}.
     *
     * @return list<array{uid: int, CType: string, colPos: int, header: string, bodytext: string}>
     */
    public function getPageContentMetadata(int $pageUid, int $language): array
    {
        $metadata = [];
        foreach ($this->pageContentRecords->contentElementsOf($pageUid, $language) as $row) {
            $metadata[] = [
                'uid' => (int)$row['uid'],
                'CType' => (string)$row['CType'],
                'colPos' => (int)$row['colPos'],
                'header' => (string)$row['header'],
                'bodytext' => (string)$row['bodytext'],
            ];
        }

        return $metadata;
    }
}
