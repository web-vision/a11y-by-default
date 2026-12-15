import { EditorView, highlightSpecialChars } from '@codemirror/view';
import { EditorState } from '@codemirror/state';
import { html } from '@codemirror/lang-html';
import { syntaxHighlighting, defaultHighlightStyle } from '@codemirror/language';

const TAG_NAME = 'a11y-code-viewer';
const STYLE_ID = 'a11y-code-viewer-style';
// TYPO3's own <typo3-t3editor-codemirror> only exposes a `readonly` flag,
// which still leaves the field focusable with a blinking caret and focus
// ring — it reads as a disabled editor rather than a code display. Building
// directly on the CodeMirror packages TYPO3's backend already loads via its
// importmap (see EXT:backend Configuration/JavaScriptModules.php) lets us
// combine EditorState.readOnly with EditorView.editable(false), which drops
// the caret entirely instead of just rejecting edits.
class A11yCodeViewer extends HTMLElement {
    constructor() {
        super(...arguments);
        this.view = null;
        this.observer = null;
    }
    connectedCallback() {
        if (this.view !== null) {
            return;
        }
        injectStyles();
        if (typeof IntersectionObserver === 'undefined') {
            this.mount();
            return;
        }
        // Issue snippets sit inside collapsed accordion panels (zero height until
        // expanded), so mount lazily on first visibility instead of paying for a
        // CodeMirror instance per hidden issue. Matches the observer pattern
        // TYPO3 core itself uses for lazy-loaded code editors.
        this.observer = new IntersectionObserver((entries) => {
            if (entries.some((entry) => entry.intersectionRatio > 0)) {
                this.mount();
            }
        }, { root: document.body });
        this.observer.observe(this);
    }
    disconnectedCallback() {
        this.observer?.disconnect();
        this.observer = null;
        this.view?.destroy();
        this.view = null;
    }
    mount() {
        this.observer?.disconnect();
        this.observer = null;
        const source = this.textContent ?? '';
        this.textContent = '';
        this.view = new EditorView({
            parent: this,
            state: EditorState.create({
                doc: source,
                extensions: [
                    EditorState.readOnly.of(true),
                    EditorView.editable.of(false),
                    EditorView.lineWrapping,
                    highlightSpecialChars(),
                    html(),
                    syntaxHighlighting(defaultHighlightStyle, { fallback: true }),
                ],
            }),
        });
    }
}
function injectStyles() {
    if (document.getElementById(STYLE_ID) !== null) {
        return;
    }
    const style = document.createElement('style');
    style.id = STYLE_ID;
    style.textContent = `
    ${TAG_NAME} {
      display: block;
      margin-bottom: .25rem;
    }
    ${TAG_NAME} .cm-editor {
      border: var(--typo3-input-border-width, 1px) solid var(--typo3-input-border-color, #b3b3b3);
      border-radius: var(--typo3-input-border-radius, .25rem);
      font-size: .8125rem;
    }
    ${TAG_NAME} .cm-scroller {
      max-height: 12rem;
    }
  `;
    document.head.appendChild(style);
}
if (customElements.get(TAG_NAME) === undefined) {
    customElements.define(TAG_NAME, A11yCodeViewer);
}

class FilterController {
    bindSeverityToggles(resultsContainer) {
        document.querySelectorAll('.a11y-filter-severity').forEach((filterInput) => {
            this.syncToggleActiveState(filterInput);
            filterInput.addEventListener('change', () => {
                this.syncToggleActiveState(filterInput);
                this.applyFilters(resultsContainer);
            });
        });
    }
    // The severity toggle is a `.btn-check` input with a `.btn` label, TYPO3's own
    // pattern for button-styled options (see core's clipboard/localization panels).
    // Its "on" look is the label's real severity color class; "off" (including
    // disabled — a severity with zero findings in the active view) falls back to
    // the neutral `btn-default`, so a disabled button never looks clickable.
    syncToggleActiveState(input) {
        const label = document.querySelector(`label[for="${input.id}"]`);
        const btnClass = label?.dataset['btnClass'];
        if (label === null || label === undefined || btnClass === undefined) {
            return;
        }
        const isActive = input.checked && !input.disabled;
        label.classList.toggle(btnClass, isActive);
        label.classList.toggle('btn-default', !isActive);
    }
    // Severity counts/toggles are scoped to the active view tab: editors and
    // developers each see counts for only the findings assigned to them. The view
    // tab counts themselves stay totals across both, so each tab shows how many
    // findings it holds overall.
    updateFilterCounts(container) {
        const activeView = this.getActiveResponsibilityView();
        const severityCounts = { critical: 0, serious: 0, moderate: 0, minor: 0 };
        const viewCounts = { editor: 0, developer: 0 };
        container.querySelectorAll('[data-impact]').forEach((card) => {
            const impact = card.dataset['impact'] ?? '';
            const responsibility = card.dataset['responsibility'] === 'editor' ? 'editor' : 'developer';
            viewCounts[responsibility] += 1;
            if (responsibility === activeView && impact in severityCounts) {
                severityCounts[impact] += 1;
            }
        });
        Object.entries(severityCounts).forEach(([impact, count]) => {
            const countEl = document.querySelector(`[data-severity-count="${impact}"]`);
            if (countEl !== null) {
                countEl.textContent = String(count);
            }
            const checkbox = document.getElementById(`a11y-filter-severity-${impact}`);
            if (checkbox !== null) {
                checkbox.disabled = count === 0;
                this.syncToggleActiveState(checkbox);
            }
        });
        Object.keys(viewCounts).forEach((view) => {
            const countEl = document.querySelector(`[data-view-count="${view}"]`);
            if (countEl !== null) {
                countEl.textContent = String(viewCounts[view]);
            }
        });
    }
    applyFilters(container) {
        const activeSeverities = this.getActiveSeverityFilters();
        const activeView = this.getActiveResponsibilityView();
        container.querySelectorAll('[data-severity-group]').forEach((group) => {
            const severityActive = activeSeverities.has(group.dataset['severityGroup'] ?? '');
            let visibleCount = 0;
            group.querySelectorAll('[data-impact]').forEach((card) => {
                const matchesView = activeView === 'developer'
                    ? card.dataset['responsibility'] !== 'editor'
                    : card.dataset['responsibility'] === 'editor';
                const visible = severityActive && matchesView;
                card.classList.toggle('d-none', !visible);
                if (visible) {
                    visibleCount += 1;
                }
            });
            group.classList.toggle('d-none', visibleCount === 0);
            const countBadge = group.querySelector('[data-severity-group-count]');
            if (countBadge !== null) {
                countBadge.textContent = String(visibleCount);
            }
        });
        this.updateResultCounts(container);
    }
    getActiveResponsibilityView() {
        const activeTab = document.querySelector('[role="tab"][data-view][aria-selected="true"]');
        return activeTab?.dataset['view'] === 'developer' ? 'developer' : 'editor';
    }
    getActiveSeverityFilters() {
        const checkboxes = document.querySelectorAll('.a11y-filter-severity');
        return new Set(Array.from(checkboxes)
            .filter((checkbox) => checkbox.checked)
            .map((checkbox) => checkbox.value));
    }
    updateResultCounts(container) {
        const countVisible = (headingId) => container.querySelectorAll(`[aria-labelledby="${headingId}"] [data-impact]:not(.d-none)`).length;
        const violationsBadge = document.getElementById('a11y-violations-count');
        if (violationsBadge !== null) {
            violationsBadge.textContent = String(countVisible('a11y-violations-heading'));
        }
        const incompleteBadge = document.getElementById('a11y-incomplete-count');
        if (incompleteBadge !== null) {
            incompleteBadge.textContent = String(countVisible('a11y-incomplete-heading'));
        }
    }
}

class ViewTabController {
    constructor(filterController) {
        this.filterController = filterController;
    }
    bind(resultsContainer) {
        const viewTabs = Array.from(document.querySelectorAll('[role="tab"][data-view]'));
        const activateViewTab = (tab) => {
            viewTabs.forEach((otherTab) => {
                const isActive = otherTab === tab;
                otherTab.setAttribute('aria-selected', String(isActive));
                otherTab.setAttribute('tabindex', isActive ? '0' : '-1');
                otherTab.classList.toggle('active', isActive);
            });
            resultsContainer.setAttribute('aria-labelledby', tab.id);
            this.filterController.updateFilterCounts(resultsContainer);
            this.filterController.applyFilters(resultsContainer);
        };
        viewTabs.forEach((tab, index) => {
            tab.addEventListener('click', () => activateViewTab(tab));
            tab.addEventListener('keydown', (event) => {
                const key = event.key;
                let targetIndex = null;
                if (key === 'ArrowRight' || key === 'ArrowDown') {
                    targetIndex = (index + 1) % viewTabs.length;
                }
                else if (key === 'ArrowLeft' || key === 'ArrowUp') {
                    targetIndex = (index - 1 + viewTabs.length) % viewTabs.length;
                }
                else if (key === 'Home') {
                    targetIndex = 0;
                }
                else if (key === 'End') {
                    targetIndex = viewTabs.length - 1;
                }
                if (targetIndex !== null) {
                    event.preventDefault();
                    const targetTab = viewTabs[targetIndex];
                    if (targetTab !== undefined) {
                        targetTab.focus();
                        activateViewTab(targetTab);
                    }
                }
            });
        });
    }
}

class Html {
    static escape(value) {
        return value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
}

// Static accessors for the backend's global TYPO3 object — the module runs
// inside the backend's content iframe and reads labels/settings TYPO3 core
// (or A11yController) already put on `window.TYPO3`.
class Typo3Backend {
    static getLabel(key) {
        const typo3 = window.TYPO3;
        return typo3?.lang?.[key] ?? key;
    }
    static getClassificationRules() {
        const typo3Settings = window.TYPO3;
        return typo3Settings?.settings?.a11yByDefault?.classificationRules ?? {};
    }
    // Only the outer/top backend document carries a valid, signed route token for
    // record/edit (set by TYPO3's BackendController as TYPO3.settings.FormEngine.moduleUrl)
    // — the same base URL TYPO3 core itself reuses in multi-record-selection-edit-action.js.
    // Minting a token client-side is not possible, so this pre-tokenized URL must be extended.
    static getRecordEditModuleUrl() {
        const topWindow = (window.top ?? window);
        const typo3 = topWindow['TYPO3'];
        return typo3?.settings?.FormEngine?.moduleUrl;
    }
    // The contextual (side-panel) edit route is only available from TYPO3 v14 onward.
    // A11yController only emits this setting when the route exists on the running core.
    static getContextualEditModuleUrl() {
        const typo3 = window.TYPO3;
        return typo3?.settings?.a11yByDefault?.contextualEditModuleUrl;
    }
}

class ContentElementEditLink {
    static build(contentElementUid, record) {
        const moduleUrl = Typo3Backend.getRecordEditModuleUrl();
        if (moduleUrl === undefined || moduleUrl === '') {
            return '';
        }
        // A provider that always sends its holding record also sends plain content elements as tt_content
        // records, so those keep the content element label.
        const isContentElement = record === undefined || record.table === 'tt_content';
        // Table and uid of a provider record are validated when the issues are fetched.
        const [editTable, editUid] = record !== undefined ? [record.table, record.uid] : ['tt_content', contentElementUid];
        const label = Html.escape(isContentElement
            ? Typo3Backend.getLabel('module.results.editContentElement').replace('%s', String(editUid))
            : Typo3Backend.getLabel('module.results.editRecord'));
        const linkClasses = 'btn btn-sm btn-default mb-2 d-inline-block';
        const editParameter = `edit[${editTable}][${editUid}]=edit`;
        const returnUrl = encodeURIComponent(window.location.href);
        const editHref = `${moduleUrl}&${editParameter}&module=web_a11y_by_default&returnUrl=${returnUrl}`;
        const contextualModuleUrl = Typo3Backend.getContextualEditModuleUrl();
        if (contextualModuleUrl !== undefined && contextualModuleUrl !== null && contextualModuleUrl !== '') {
            const contextualHref = `${contextualModuleUrl}&${editParameter}&module=web_a11y_by_default&returnUrl=${returnUrl}`;
            return `<typo3-backend-contextual-record-edit-trigger url="${Html.escape(contextualHref)}" edit-url="${Html.escape(editHref)}"
                 class="${linkClasses}">${label}</typo3-backend-contextual-record-edit-trigger>`;
        }
        return `<a href="${Html.escape(editHref)}"
                 class="${linkClasses}">${label}</a>`;
    }
}

/**
 * The images marked as decorative, as information: no finding, so the group never changes the result state.
 * A reviewer sees at a glance whether one of them carries information.
 */
class DecorativeImagesRenderer {
    render(images) {
        if (images.length === 0) {
            return '';
        }
        const items = images.map((image) => this.renderItem(image)).join('');
        return `<hr class="my-4">
    <section class="mb-4" aria-labelledby="a11y-decorative-heading" data-a11y-decorative-images>
        <h2 id="a11y-decorative-heading" class="h4 mb-3">
            ${Html.escape(Typo3Backend.getLabel('module.results.decorative'))}
            <span class="badge text-bg-secondary ms-1" id="a11y-decorative-count">${images.length}<span class="visually-hidden"> ${Html.escape(Typo3Backend.getLabel('module.results.decorative.countSuffix'))}</span></span>
        </h2>
        <div class="callout callout-info mb-3"><div class="callout-body"><p>${Html.escape(Typo3Backend.getLabel('module.results.decorative.info'))}</p></div></div>
        <ul class="list-unstyled d-flex flex-column gap-3">${items}</ul>
    </section>`;
    }
    // The thumbnail's alt text names the file: in this list the image is the subject, so it must not be empty.
    renderItem(image) {
        const thumbnail = /^https?:/i.test(image.src)
            ? `<img src="${Html.escape(image.src)}" alt="${Html.escape(image.fileName)}" width="64" height="64"
                 class="img-thumbnail object-fit-contain flex-shrink-0">`
            : '';
        return `<li class="d-flex align-items-center gap-3">
            ${thumbnail}
            <span class="flex-grow-1">${Html.escape(image.fileName)}</span>
            ${ContentElementEditLink.build(image.contentElementUid)}
        </li>`;
    }
}

// A per-task collapsible panel, TYPO3's own accordion pattern (see core's
// ContentElement/ElementInformation.html panel-heading/panel-collapse markup).
// Its header is just the task description — the editor/developer distinction
// is handled by the view tabs, not a per-row badge.
class IssueCardRenderer {
    constructor(classifier) {
        this.classifier = classifier;
    }
    render(issue, panelId) {
        const classification = this.classifier.classify(issue);
        const contentElementLink = classification.contentElementUid !== undefined
            ? ContentElementEditLink.build(classification.contentElementUid, classification.record)
            : '';
        const nodes = issue.nodes
            .map((node) => `<a11y-code-viewer class="mb-1">${Html.escape(node.html)}</a11y-code-viewer>`)
            .join('');
        return `<div class="panel panel-default mb-1" data-impact="${Html.escape(issue.impact)}" data-responsibility="${Html.escape(classification.responsibility)}">
        <div class="panel-heading">
            <div class="panel-heading-row">
                <button class="panel-button collapsed" type="button" data-bs-toggle="collapse"
                        data-bs-target="#${panelId}" aria-controls="${panelId}" aria-expanded="false">
                    <span class="panel-title">${Html.escape(issue.help)}</span>
                    <span class="caret"></span>
                </button>
            </div>
        </div>
        <div id="${panelId}" class="panel-collapse collapse">
            <div class="panel-body">
                <p class="card-text">${Html.escape(issue.description)}</p>
                <p class="card-text text-body-secondary small">${Html.escape(classification.hint)}</p>
                <a href="${Html.escape(issue.helpUrl)}" target="_blank" rel="noopener noreferrer"
                   class="btn btn-sm btn-default mb-2 d-inline-block" title="${Html.escape(Typo3Backend.getLabel('module.results.helpLink'))}">
                    <span aria-hidden="true">?</span>
                    <span class="visually-hidden">${Html.escape(`${Typo3Backend.getLabel('module.results.helpLink')}: ${issue.help}`)}</span>
                </a>
                ${contentElementLink}
                ${nodes}
            </div>
        </div>
    </div>`;
    }
}

const SEVERITY_LEVELS = ['critical', 'serious', 'moderate', 'minor'];
/**
 * Color per impact, red to grey: critical red, serious orange, moderate yellow, minor grey. The core has no
 * orange, so `serious` is the extension's own variant (`Resources/Public/Css/severity.css`, contrast
 * documented there). The badge, panel and button class of an impact are derived from it.
 *
 * Other places that carry severity colours: `FindingPresentation.php` (PHP counterpart) and the severity filter
 * buttons in `Resources/Private/Templates/A11y/Index.html`, which hard-code the button classes and must follow
 * this mapping.
 */
const SEVERITY_COLORS = {
    critical: 'danger',
    serious: 'a11y-severity-serious',
    moderate: 'warning',
    minor: 'secondary',
};
function isSeverity(impact) {
    return SEVERITY_LEVELS.includes(impact);
}
function severityColor(impact) {
    return isSeverity(impact) ? SEVERITY_COLORS[impact] : 'secondary';
}
function isCustomColor(color) {
    return color.startsWith('a11y-');
}
function severityPanelClass(impact) {
    const color = severityColor(impact);
    return isCustomColor(color) ? color : `panel-${color}`;
}

class IssueSectionRenderer {
    constructor(cardRenderer) {
        this.cardRenderer = cardRenderer;
    }
    render(issues, headingId, headingLabel, badgeClass, badgeId, headingInfoHtml = '') {
        const sectionId = headingId.replace(/-heading$/, '');
        const groups = issues.length === 0
            ? `<p class="text-body-secondary">${Typo3Backend.getLabel('module.results.empty')}</p>`
            : SEVERITY_LEVELS.map((level) => this.renderSeverityGroup(level, issues.filter((issue) => issue.impact === level), `${sectionId}-group-${level}`)).join('');
        return `<section class="mb-4" aria-labelledby="${headingId}">
        <h2 id="${headingId}" class="h4 mb-3">
            ${headingLabel}
            <span class="badge ${badgeClass} ms-1" id="${badgeId}">${issues.length}</span>
        </h2>
        ${headingInfoHtml}
        ${groups}
    </section>`;
    }
    // A per-severity group of tasks, mirroring TYPO3's RecordList table collapse
    // (recordlist-heading + collapse target per content type). Expanded by
    // default so task titles are visible at a glance; each task's own detail
    // panel stays collapsed until clicked.
    renderSeverityGroup(level, issues, groupId) {
        if (issues.length === 0) {
            return '';
        }
        const items = issues.map((issue, index) => this.cardRenderer.render(issue, `${groupId}-issue-${index}`)).join('');
        return `<div class="panel ${this.severityPanelClass(level)} mb-2" data-severity-group="${level}">
        <div class="panel-heading">
            <div class="panel-heading-row">
                <button class="panel-button" type="button" data-bs-toggle="collapse"
                        data-bs-target="#${groupId}" aria-controls="${groupId}" aria-expanded="true">
                    <span class="panel-title">${Html.escape(Typo3Backend.getLabel(`module.filters.severity.${level}`))}</span>
                    <span class="badge text-bg-light ms-1" data-severity-group-count>${issues.length}</span>
                    <span class="caret"></span>
                </button>
            </div>
        </div>
        <div id="${groupId}" class="panel-collapse collapse show">
            <div class="panel-body p-0">
                ${items}
            </div>
        </div>
    </div>`;
    }
    severityPanelClass(impact) {
        return severityPanelClass(impact);
    }
}

class ResultsRenderer {
    constructor(classifier, filterController) {
        this.filterController = filterController;
        this.sectionRenderer = new IssueSectionRenderer(new IssueCardRenderer(classifier));
    }
    render(container, result) {
        const successCallout = result.violations.length === 0 && result.incomplete.length === 0 && result.failedProviders.length === 0
            ? `<div class="callout callout-success mb-4"><div class="callout-body"><p>${Typo3Backend.getLabel('module.results.empty')}</p></div></div>`
            : '';
        // Provider identifiers come from foreign extensions, so they are escaped;
        // the replacer function keeps `$` sequences in them from being interpreted.
        const failedProvidersCallout = result.failedProviders.length > 0
            ? `<div class="callout callout-info mb-4"><div class="callout-body"><p>${Typo3Backend.getLabel('module.results.providerFailed').replace('%s', () => Html.escape(result.failedProviders.join(', ')))}</p></div></div>`
            : '';
        const incompleteInfoCallout = `<div class="callout callout-info mb-3"><div class="callout-body"><p>${Typo3Backend.getLabel('module.results.incomplete.info')}</p></div></div>`;
        container.innerHTML = `
        ${failedProvidersCallout}
        ${successCallout}
        ${this.sectionRenderer.render(result.violations, 'a11y-violations-heading', Typo3Backend.getLabel('module.results.violations'), 'text-bg-danger', 'a11y-violations-count')}
        <hr class="my-4">
        ${this.sectionRenderer.render(result.incomplete, 'a11y-incomplete-heading', Typo3Backend.getLabel('module.results.incomplete'), 'text-bg-warning', 'a11y-incomplete-count', incompleteInfoCallout)}
        ${new DecorativeImagesRenderer().render(result.decorativeImages ?? [])}`;
        this.filterController.updateFilterCounts(container);
        this.filterController.applyFilters(container);
    }
}

class StatusView {
    static showLoading(container) {
        container.innerHTML = `<typo3-backend-progress-bar
          label="${Html.escape(Typo3Backend.getLabel('module.loading'))}">
      </typo3-backend-progress-bar>`;
    }
    // The detail carries the technical cause (an English error message) below
    // the translated message, so a failed scan still reads in the user's language.
    static showError(container, message, detail = '') {
        const detailHtml = detail !== '' ? `<p class="small mb-0" lang="en">${Html.escape(detail)}</p>` : '';
        container.innerHTML = `<div class="callout callout-danger a11y-error" role="alert">
          <div class="callout-body"><p>${Html.escape(message)}</p>${detailHtml}</div>
      </div>`;
    }
}

/**
 * The file name a src or href points to: the last path segment without query and fragment, URL-decoded.
 *
 * The matchers of an image are complete file names, the original and every processed file
 * (`csm_<basename>_<hash>.<ext>`, `preview_<basename>_<hash>.<ext>`), so only the whole last segment may match.
 * A substring would let `a.jpg` match `data.jpg` and `bg.jpg` match `logo-bg.jpg`.
 */
function extractFileName(srcOrHref) {
    const path = srcOrHref.split('#')[0].split('?')[0];
    const segment = path.substring(path.lastIndexOf('/') + 1);
    try {
        return decodeURIComponent(segment);
    }
    catch {
        return segment;
    }
}
function matchImageSource(srcOrHref, index) {
    const value = srcOrHref.trim();
    if (value === '') {
        return undefined;
    }
    const fileName = extractFileName(value);
    if (fileName === '') {
        return undefined;
    }
    const matches = index.images.filter((image) => image.matchers.some((matcher) => matcher !== '' && matcher === fileName));
    const match = matches[0];
    if (match === undefined) {
        return undefined;
    }
    const decorativeCount = matches.filter((image) => image.isDecorative).length;
    return {
        contentElementUid: match.contentElementUid,
        hasAltData: match.hasAltData,
        alternative: match.alternative,
        title: match.title,
        fileName: match.fileName,
        isDecorative: decorativeCount === matches.length,
        decorativeConflict: decorativeCount > 0 && decorativeCount < matches.length,
    };
}

/**
 * Builds an absolute child-combinator selector for an element, used where an own check has no axe target.
 */
function buildSelector(element) {
    const parts = [];
    let current = element;
    while (current !== null && current.parentElement !== null) {
        const tag = current.tagName.toLowerCase();
        const siblings = Array.from(current.parentElement.children);
        parts.unshift(`${tag}:nth-child(${siblings.indexOf(current) + 1})`);
        current = current.parentElement;
    }
    return ['html', ...parts].join(' > ');
}

const DECORATIVE_IGNORED_RULE_ID = 'a11y-img-decorative-ignored';
const ALT_EMPTY_NOT_DECORATIVE_RULE_ID = 'a11y-img-alt-empty-not-decorative';
const DECORATIVE_IMAGE_RULE_IDS = [
    DECORATIVE_IGNORED_RULE_ID,
    ALT_EMPTY_NOT_DECORATIVE_RULE_ID,
];
const HELP_URL = 'https://www.w3.org/WAI/tutorials/images/decorative/';
const DECORATIVE_ROLES = ['presentation', 'none'];
function isDecorativeImageRule(ruleId) {
    return DECORATIVE_IMAGE_RULE_IDS.includes(ruleId);
}
function describeDecorativeRule(ruleId, resolveLabel) {
    return {
        impact: 'serious',
        description: resolveLabel(`rule.${ruleId}.description`),
        help: resolveLabel(`rule.${ruleId}.help`),
        helpUrl: HELP_URL,
        tags: ['best-practice'],
    };
}
function hasEmptyAlt(img) {
    const alt = img.getAttribute('alt');
    return alt !== null && alt.trim() === '';
}
function hasPresentationRole(img) {
    return DECORATIVE_ROLES.includes((img.getAttribute('role') ?? '').trim().toLowerCase());
}
/**
 * The single place that decides what a decorative flag means for a rendered image (the four built-in image
 * rules skip flagged images). Used by the axe custom rules and by the HTML CodeSniffer path alike.
 *
 * Flagged and rendered with a text: the template ignores the flag, a developer matter.
 * Not flagged and rendered with an empty alt: axe and HTML CodeSniffer both take that as decorative and stay
 * silent, so the editor has to hear about it. With stored alt text the template discarded it: a developer matter.
 * An image without a match carries no flag; without any alt attribute axe image-alt reports it as before.
 */
function evaluateDecorativeImage(img, match) {
    if (match === undefined) {
        return null;
    }
    if (match.isDecorative) {
        return hasEmptyAlt(img) || hasPresentationRole(img)
            ? null
            : { ruleId: DECORATIVE_IGNORED_RULE_ID, dataAvailable: true };
    }
    if (!hasEmptyAlt(img)) {
        return null;
    }
    return { ruleId: ALT_EMPTY_NOT_DECORATIVE_RULE_ID, dataAvailable: match.hasAltData || match.decorativeConflict };
}
function evaluateImageElement(img, index) {
    return evaluateDecorativeImage(img, matchImageSource(img.getAttribute('src') ?? '', index));
}
/**
 * The same rules as axe custom rules, for axe.configure({ checks, rules }). A check returns true when the
 * image passes.
 */
function buildAxeDecorativeConfiguration(index, resolveLabel) {
    const checks = [];
    const rules = [];
    for (const ruleId of DECORATIVE_IMAGE_RULE_IDS) {
        const description = describeDecorativeRule(ruleId, resolveLabel);
        const checkId = `${ruleId}-check`;
        checks.push({
            id: checkId,
            evaluate: (node) => evaluateImageElement(node, index)?.ruleId !== ruleId,
            metadata: { impact: description.impact, messages: { pass: '', fail: description.help, incomplete: '' } },
        });
        rules.push({
            id: ruleId,
            selector: 'img',
            any: [checkId],
            tags: description.tags,
            metadata: { description: description.description, help: description.help, helpUrl: description.helpUrl },
        });
    }
    return { checks, rules };
}
/**
 * HTML CodeSniffer has no custom rules, so the module runs as an own check after the engine, like
 * ImageRulesCheck.
 */
class DecorativeImageCheck {
    constructor(resolveLabel) {
        this.resolveLabel = resolveLabel;
    }
    run(document, index) {
        const issues = [];
        document.querySelectorAll('img').forEach((img) => {
            const match = matchImageSource(img.getAttribute('src') ?? '', index);
            const verdict = evaluateDecorativeImage(img, match);
            if (verdict === null || match === undefined) {
                return;
            }
            const node = {
                html: img.outerHTML,
                target: [buildSelector(img)],
                contentElementUid: match.contentElementUid,
                dataAvailable: verdict.dataAvailable,
                fileName: match.fileName,
            };
            issues.push({ id: verdict.ruleId, ...describeDecorativeRule(verdict.ruleId, this.resolveLabel), nodes: [node] });
        });
        return issues;
    }
}
/**
 * The rendered images whose reference is marked as decorative, once per image file.
 */
function collectDecorativeImages(document, index) {
    const images = [];
    const seen = new Set();
    document.querySelectorAll('img').forEach((img) => {
        const match = matchImageSource(img.getAttribute('src') ?? '', index);
        const src = img.currentSrc !== '' ? img.currentSrc : img.src;
        if (match === undefined || !match.isDecorative || src === '' || seen.has(src)) {
            return;
        }
        seen.add(src);
        images.push({ contentElementUid: match.contentElementUid, fileName: match.fileName, src });
    });
    return images;
}

const EMPTY_CONTENT_FACTS_INDEX = {
    headings: [],
    links: [],
    images: [],
    tables: [],
    contentElementUids: new Set(),
    storedMarkup: new Map(),
    rawMarkupUids: new Set(),
};
function buildContentFactsIndex(facts) {
    const contentElementUids = new Set();
    const storedMarkup = new Map();
    const rawMarkupUids = new Set();
    const index = {
        headings: [],
        links: [],
        images: [],
        tables: [],
        contentElementUids,
        storedMarkup,
        rawMarkupUids,
    };
    for (const [uidKey, elementFacts] of Object.entries(facts)) {
        const contentElementUid = Number(uidKey);
        contentElementUids.add(contentElementUid);
        if (elementFacts.rawMarkup === true) {
            rawMarkupUids.add(contentElementUid);
        }
        elementFacts.headings.forEach((heading) => index.headings.push({ text: heading.text, contentElementUid }));
        elementFacts.links.forEach((link) => index.links.push({ text: link.text, href: link.href, contentElementUid }));
        elementFacts.images.forEach((image) => index.images.push({ ...image, contentElementUid }));
        elementFacts.tables.forEach((table) => index.tables.push({ ...table, contentElementUid }));
        if (elementFacts.markup !== undefined && elementFacts.markup.length > 0) {
            storedMarkup.set(contentElementUid, elementFacts.markup);
        }
    }
    return index;
}
function normalizeText(text) {
    return text.trim().replace(/\s+/g, ' ').toLowerCase();
}

const REDUNDANT_IMG_TITLE_RULE_ID = 'a11y-redundant-img-title';
const MIN_ALT_LENGTH = 5;
const REDUNDANT_PREFIX = /^(?:(?:ein|eine|das|a|an|the) )?(?:foto|bild|grafik|abbildung|image|picture|photo|graphic|screenshot)(?: (?:von|vom|zeigt|of|shows|showing)\b|:|$)/u;
const IMAGE_EXTENSION = /\.(?:jpe?g|png|gif|webp|svg|avif|tiff?|bmp|heic)$/;
const GENERATED_NAME = /^(?:img|dsc|dscn|dscf|pxl|mvimg|screenshot|bildschirmfoto)[-_ ]?\d{3,}/;
function stripExtension(name) {
    return name.replace(/\.[^./]+$/, '');
}
const IMAGE_RULES$1 = [
    {
        id: REDUNDANT_IMG_TITLE_RULE_ID,
        impact: 'minor',
        isViolated: (alt, title) => {
            const normalizedAlt = normalizeText(alt);
            return normalizedAlt !== '' && normalizedAlt === normalizeText(title);
        },
    },
    {
        id: 'a11y-img-alt-too-short',
        impact: 'minor',
        isViolated: (alt) => {
            // An empty alt text is the decorative case, not a short one.
            const length = [...normalizeText(alt)].length;
            return length > 0 && length < MIN_ALT_LENGTH;
        },
    },
    {
        id: 'a11y-img-alt-redundant-prefix',
        impact: 'minor',
        isViolated: (alt) => REDUNDANT_PREFIX.test(normalizeText(alt)),
    },
    {
        id: 'a11y-img-alt-filename',
        impact: 'serious',
        isViolated: (alt, _title, fileName) => {
            const normalizedAlt = normalizeText(alt);
            const normalizedName = normalizeText(fileName);
            return ((normalizedName !== '' &&
                (normalizedAlt === normalizedName || normalizedAlt === stripExtension(normalizedName))) ||
                IMAGE_EXTENSION.test(normalizedAlt) ||
                GENERATED_NAME.test(normalizedAlt));
        },
    },
];
/**
 * Own checks (neither axe-core nor HTML CodeSniffer ships them) for the alt and title text of images.
 *
 * One issue is emitted per image and violated rule so each gets its own classification and edit link.
 * Images marked as decorative are skipped. Images without alt text are skipped: a missing or empty alt is image-alt's concern or the editor's
 * decorative choice.
 * ViolationClassifier sends a matched node with dataAvailable !== true to the editor, hence:
 * stored values violate the rule -> dataAvailable false -> editor;
 * stored values fine but output violates (template changes the text) -> dataAvailable true -> developer;
 * unmatched image -> no content element -> developer.
 */
class ImageRulesCheck {
    constructor(resolveLabel) {
        this.resolveLabel = resolveLabel;
    }
    run(document, index) {
        const issues = [];
        document.querySelectorAll('img[alt]').forEach((img) => {
            const alt = img.getAttribute('alt') ?? '';
            if (normalizeText(alt) === '') {
                return;
            }
            const title = img.getAttribute('title') ?? '';
            const src = img.getAttribute('src') ?? '';
            const match = matchImageSource(src, index);
            // A decorative image is no subject for texts: a template that still renders one is reported by
            // a11y-img-decorative-ignored.
            if (match?.isDecorative === true) {
                return;
            }
            const renderedFileName = this.fileNameFromSrc(src);
            for (const rule of IMAGE_RULES$1) {
                const violatedOutput = rule.isViolated(alt, title, renderedFileName) ||
                    (match !== undefined && match.fileName !== '' && rule.isViolated(alt, title, match.fileName));
                if (!violatedOutput) {
                    continue;
                }
                const node = { html: img.outerHTML, target: [buildSelector(img)] };
                if (match !== undefined) {
                    node.contentElementUid = match.contentElementUid;
                    node.dataAvailable = !rule.isViolated(match.alternative, match.title, match.fileName);
                    node.fileName = match.fileName;
                }
                issues.push({
                    id: rule.id,
                    impact: rule.impact,
                    description: this.resolveLabel(`rule.${rule.id}.description`),
                    help: this.resolveLabel(`rule.${rule.id}.help`),
                    helpUrl: 'https://www.w3.org/WAI/tutorials/images/',
                    tags: ['best-practice'],
                    nodes: [node],
                });
            }
        });
        return issues;
    }
    fileNameFromSrc(src) {
        const lastSegment = src.split(/[?#]/)[0].split('/').pop() ?? '';
        try {
            return decodeURIComponent(lastSegment);
        }
        catch {
            return lastSegment;
        }
    }
}

const OPENING_MARKER = /^a11y-ce:(\d+)$/;
const CLOSING_MARKER = /^\/a11y-ce:(\d+)$/;
/**
 * The content element a node is rendered in, read from the HTML comments the frontend puts around every content
 * element when the page is rendered for the scan (`<!--a11y-ce:12-->…<!--/a11y-ce:12-->`). Of nested content
 * elements, e.g. one shown through a shortcut, the innermost one is returned.
 */
function findMarkedContentElementUid(node) {
    const page = node.ownerDocument;
    const comments = page.createTreeWalker(page, NodeFilter.SHOW_COMMENT);
    const openContentElements = [];
    for (let comment = comments.nextNode(); comment !== null; comment = comments.nextNode()) {
        if ((node.compareDocumentPosition(comment) & Node.DOCUMENT_POSITION_PRECEDING) === 0) {
            break;
        }
        const text = comment.nodeValue ?? '';
        const opening = OPENING_MARKER.exec(text);
        if (opening !== null) {
            openContentElements.push(Number(opening[1]));
            continue;
        }
        const closing = CLOSING_MARKER.exec(text);
        if (closing !== null) {
            const closedUid = Number(closing[1]);
            const position = openContentElements.lastIndexOf(closedUid);
            if (position !== -1) {
                openContentElements.length = position;
            }
        }
    }
    return openContentElements[openContentElements.length - 1];
}

function matchHeadingText(text, index) {
    const normalized = normalizeText(text);
    if (normalized === '') {
        return undefined;
    }
    const match = index.headings.find((heading) => normalizeText(heading.text) === normalized);
    return match?.contentElementUid;
}

function matchTextAgainstKnownContent(text, index) {
    const normalized = normalizeText(text);
    if (normalized === '') {
        return undefined;
    }
    const headingMatch = index.headings.find((heading) => normalizeText(heading.text) === normalized);
    if (headingMatch !== undefined) {
        return headingMatch.contentElementUid;
    }
    const linkMatch = index.links.find((link) => normalizeText(link.text) === normalized);
    return linkMatch?.contentElementUid;
}
function parseUrl(value, base) {
    try {
        return new URL(value, base);
    }
    catch {
        return undefined;
    }
}
/**
 * Returns scheme, host, path, query and fragment of an href, resolved against the given base, or undefined for an
 * href whose rendered URL cannot be known here (t3:// references and legacy page ids are resolved by the frontend).
 * A trailing slash is dropped, as TYPO3 routes a page with and without it.
 */
function normalizeHref(href, base) {
    // A typolink parameter (header_link) appends target, class and title to the URL, separated by whitespace.
    const value = href.trim().split(/\s+/)[0] ?? '';
    if (value === '' || value.startsWith('t3:') || /^\d+$/.test(value)) {
        return undefined;
    }
    const url = parseUrl(value, base);
    if (url === undefined) {
        return undefined;
    }
    const path = url.pathname.length > 1 ? url.pathname.replace(/\/+$/, '') : url.pathname;
    return `${url.protocol}//${url.host}${path}${url.search}${url.hash}`;
}
function matchHrefAgainstKnownLinks(anchor, index) {
    const base = anchor.baseURI;
    const rendered = normalizeHref(anchor.getAttribute('href') ?? '', base);
    if (rendered === undefined) {
        return undefined;
    }
    // A stored relative path is rendered relative to the site root; only a bare fragment or query stays on the page.
    const siteRoot = parseUrl('/', base)?.href ?? base;
    const match = index.links.find((link) => normalizeHref(link.href, /^\s*[#?]/.test(link.href) ? base : siteRoot) === rendered);
    return match?.contentElementUid;
}
function matchLink(anchor, index) {
    const text = anchor.textContent ?? '';
    const ariaLabel = anchor.getAttribute('aria-label') ?? '';
    const textMatch = matchTextAgainstKnownContent(text, index) ?? matchTextAgainstKnownContent(ariaLabel, index);
    if (textMatch !== undefined) {
        return { contentElementUid: textMatch, hasAltData: false, alternative: '', title: '', fileName: '' };
    }
    const hrefMatch = matchHrefAgainstKnownLinks(anchor, index);
    if (hrefMatch !== undefined) {
        return { contentElementUid: hrefMatch, hasAltData: false, alternative: '', title: '', fileName: '' };
    }
    const image = anchor.querySelector('img');
    return image !== null ? matchImageSource(image.getAttribute('src') ?? '', index) : undefined;
}

/**
 * Attributes the rendering of a stored text keeps. Link targets, image sources, classes and ids are changed or added
 * by the rendering, so they cannot tell the markup of the editor from the one of the template.
 */
const KEPT_ATTRIBUTES = ['role', 'lang', 'tabindex', 'type', 'name', 'scope', 'headers', 'summary', 'alt', 'for'];
function keptAttributes(element) {
    return element
        .getAttributeNames()
        .filter((name) => KEPT_ATTRIBUTES.includes(name) || name.startsWith('aria-'))
        .sort()
        .map((name) => `${name}=${element.getAttribute(name) ?? ''}`)
        .join(' ');
}
function isSameElement(rendered, stored) {
    return (normalizeText(rendered.textContent ?? '') === normalizeText(stored.textContent ?? '') &&
        keptAttributes(rendered) === keptAttributes(stored));
}
/**
 * Whether the stored texts of a content element contain the rendered element: the same tag with the same text and
 * the same attributes the rendering keeps. Such an element comes from the editor; an element the stored texts do not
 * contain is added by the template, even when it is rendered between the markers of the content element.
 */
function isStoredMarkup(rendered, storedTexts) {
    if (storedTexts.length === 0) {
        return false;
    }
    const stored = new DOMParser().parseFromString(`<body>${storedTexts.join('\n')}</body>`, 'text/html');
    const candidates = stored.body.getElementsByTagName(rendered.localName);
    return [...candidates].some((candidate) => isSameElement(rendered, candidate));
}

const OVERLAP_THRESHOLD = 0.6;
function getLiveCellTexts(table) {
    return Array.from(table.querySelectorAll('td, th'))
        .map((cell) => normalizeText(cell.textContent ?? ''))
        .filter((text) => text !== '');
}
function overlapRatio(liveCellTexts, knownCellTexts) {
    if (liveCellTexts.length === 0) {
        return 0;
    }
    const known = new Set(knownCellTexts.map((text) => normalizeText(text)));
    const overlapping = liveCellTexts.filter((text) => known.has(text)).length;
    return overlapping / liveCellTexts.length;
}
function matchTable(table, index) {
    const liveCellTexts = getLiveCellTexts(table);
    if (liveCellTexts.length === 0) {
        return undefined;
    }
    let bestUid;
    let bestRatio = OVERLAP_THRESHOLD;
    for (const fact of index.tables) {
        const ratio = overlapRatio(liveCellTexts, fact.cellTexts);
        if (ratio >= bestRatio) {
            bestRatio = ratio;
            bestUid = fact.contentElementUid;
        }
    }
    return bestUid;
}

const HEADING_RULES = new Set(['heading-order']);
const IMAGE_RULES = new Set(['image-alt', 'input-image-alt', 'area-alt']);
const LINK_RULES = new Set(['link-name']);
const TABLE_RULES = new Set(['td-headers-attr', 'th-has-data-cells']);
function resolveHeadingMatch(element, index) {
    const uid = matchHeadingText(element.textContent ?? '', index);
    return uid !== undefined ? { contentElementUid: uid } : {};
}
function resolveImageMatch(ruleId, element, index) {
    const attribute = ruleId === 'area-alt' ? 'href' : 'src';
    const match = matchImageSource(element.getAttribute(attribute) ?? '', index);
    if (match === undefined) {
        return {};
    }
    // A decorative image has no alt text to maintain, so an engine finding on it is not the editor's.
    return {
        contentElementUid: match.contentElementUid,
        dataAvailable: match.hasAltData || match.isDecorative,
        fileName: match.fileName,
    };
}
function resolveDecorativeImageMatch(element, index) {
    const match = matchImageSource(element.getAttribute('src') ?? '', index);
    const verdict = evaluateImageElement(element, index);
    return match !== undefined && verdict !== null
        ? { contentElementUid: match.contentElementUid, dataAvailable: verdict.dataAvailable, fileName: match.fileName }
        : {};
}
function resolveLinkMatch(element, index) {
    const match = matchLink(element, index);
    return match !== undefined ? { contentElementUid: match.contentElementUid, dataAvailable: match.hasAltData } : {};
}
function resolveTableMatch(element, index) {
    const table = element.closest('table');
    const uid = table !== null ? matchTable(table, index) : undefined;
    return uid !== undefined ? { contentElementUid: uid } : {};
}
function resolveRuleMatch(ruleId, element, index) {
    if (HEADING_RULES.has(ruleId)) {
        return resolveHeadingMatch(element, index);
    }
    if (IMAGE_RULES.has(ruleId)) {
        return resolveImageMatch(ruleId, element, index);
    }
    if (isDecorativeImageRule(ruleId)) {
        return resolveDecorativeImageMatch(element, index);
    }
    if (LINK_RULES.has(ruleId)) {
        return resolveLinkMatch(element, index);
    }
    if (TABLE_RULES.has(ruleId)) {
        return resolveTableMatch(element, index);
    }
    return {};
}
/**
 * Dispatches to the matcher appropriate for the given axe/HTML CodeSniffer rule id, correlating the live
 * offending DOM element against known database content (see ContentFactsService on the PHP side) instead of
 * relying on any particular template's markup conventions. A node no matcher assigns belongs to the content element
 * of the page whose markers enclose it, as long as the stored texts of that element contain the node. Markup the
 * template renders between the markers, such as an icon or a heading of an empty header field, stays unassigned.
 */
function resolveContentMatch(ruleId, element, index) {
    if (element === null) {
        return {};
    }
    const match = resolveRuleMatch(ruleId, element, index);
    if (match.contentElementUid !== undefined) {
        return withRawMarkup(match, index);
    }
    const markedUid = findMarkedContentElementUid(element);
    if (markedUid === undefined || !index.contentElementUids.has(markedUid)) {
        return match;
    }
    return isStoredMarkup(element, index.storedMarkup.get(markedUid) ?? [])
        ? withRawMarkup({ contentElementUid: markedUid }, index)
        : match;
}
function withRawMarkup(match, index) {
    return match.contentElementUid !== undefined && index.rawMarkupUids?.has(match.contentElementUid) === true
        ? { ...match, rawMarkup: true }
        : match;
}

/**
 * axe-core preloads the CSSOM of every stylesheet on the page (fetching cross-origin
 * ones via XHR) purely to feed the experimental "css-orientation-lock" rule. In the
 * backend preview iframe this generates a flood of failed CSS requests for
 * third-party/CDN stylesheets we have no CORS control over, so both the preload and
 * the rule are disabled here.
 */
const AXE_RUN_OPTIONS = {
    preload: { assets: ['media'] },
    rules: { 'css-orientation-lock': { enabled: false } },
};
class AxeEngine {
    constructor(iframe, axeJsUrl, contentFactsIndex = EMPTY_CONTENT_FACTS_INDEX, localeUrl = '', resolveLabel = (key) => Typo3Backend.getLabel(key)) {
        this.iframe = iframe;
        this.axeJsUrl = axeJsUrl;
        this.contentFactsIndex = contentFactsIndex;
        this.localeUrl = localeUrl;
        this.resolveLabel = resolveLabel;
    }
    async run() {
        await this.injectScript(this.axeJsUrl);
        await this.applyLocale();
        this.registerDecorativeRules();
        const results = await this.executeAxe();
        return {
            violations: this.normalizeResults(results.violations),
            incomplete: this.normalizeResults(results.incomplete),
            passes: this.normalizeResults(results.passes),
            url: results.url,
        };
    }
    injectScript(src) {
        return new Promise((resolve, reject) => {
            const iframeDocument = this.iframe.contentDocument;
            if (iframeDocument === null) {
                reject(new Error('Cannot access iframe document'));
                return;
            }
            const script = iframeDocument.createElement('script');
            script.src = src;
            script.onload = () => resolve();
            script.onerror = () => reject(new Error(`Failed to load script: ${src}`));
            iframeDocument.head.appendChild(script);
        });
    }
    // axe-core reports in English unless a locale is configured before the run.
    // A missing or mismatching locale file must not break the scan, so any
    // failure here keeps the built-in English messages.
    async applyLocale() {
        const axe = this.iframe.contentWindow?.axe;
        if (this.localeUrl === '' || axe === undefined) {
            return;
        }
        try {
            const response = await fetch(this.localeUrl);
            if (response.ok) {
                axe.configure({ locale: await response.json() });
            }
        }
        catch {
            // Keep the English messages.
        }
    }
    // The rules about the decorative flag are axe custom rules, so axe reports them like its own.
    registerDecorativeRules() {
        const axe = this.iframe.contentWindow?.axe;
        axe?.configure(buildAxeDecorativeConfiguration(this.contentFactsIndex, this.resolveLabel));
    }
    async executeAxe() {
        const iframeWindow = this.iframe.contentWindow;
        if (iframeWindow?.axe === undefined) {
            throw new Error('axe-core not available in iframe');
        }
        return iframeWindow.axe.run(iframeWindow.document, AXE_RUN_OPTIONS);
    }
    normalizeResults(results) {
        return results.map((result) => ({
            id: result.id,
            impact: result.impact ?? 'minor',
            description: result.description,
            help: result.help,
            helpUrl: result.helpUrl,
            tags: result.tags,
            // The own rules keep the texts and the severity of the module, whatever the axe build derives from them.
            ...(isDecorativeImageRule(result.id) ? describeDecorativeRule(result.id, this.resolveLabel) : {}),
            nodes: result.nodes.map((node) => this.normalizeNode(result.id, node)),
        }));
    }
    normalizeNode(ruleId, node) {
        const element = this.resolveElement(node.target);
        const match = resolveContentMatch(ruleId, element, this.contentFactsIndex);
        return {
            html: node.html,
            target: node.target,
            ...(node.failureSummary !== undefined ? { failureSummary: node.failureSummary } : {}),
            ...match,
        };
    }
    resolveElement(target) {
        const selector = target[target.length - 1];
        if (selector === undefined) {
            return null;
        }
        try {
            return this.iframe.contentDocument?.querySelector(selector) ?? null;
        }
        catch {
            return null;
        }
    }
}

class HtmlCsEngine {
    constructor(iframe, htmlcsJsUrl, contentFactsIndex = EMPTY_CONTENT_FACTS_INDEX, language = 'en') {
        this.iframe = iframe;
        this.htmlcsJsUrl = htmlcsJsUrl;
        this.contentFactsIndex = contentFactsIndex;
        this.language = language;
    }
    async run() {
        await this.injectScript(this.htmlcsJsUrl);
        const messages = await this.executeHtmlCs();
        const violations = this.normalizeMessages(messages, 1);
        const incomplete = this.normalizeMessages(messages, 2);
        const passes = [];
        return { violations, incomplete, passes, url: this.iframe.src };
    }
    injectScript(src) {
        return new Promise((resolve, reject) => {
            const iframeDocument = this.iframe.contentDocument;
            if (iframeDocument === null) {
                reject(new Error('Cannot access iframe document'));
                return;
            }
            const script = iframeDocument.createElement('script');
            script.src = src;
            script.onload = () => resolve();
            script.onerror = () => reject(new Error(`Failed to load HTMLCS: ${src}`));
            iframeDocument.head.appendChild(script);
        });
    }
    executeHtmlCs() {
        return new Promise((resolve, reject) => {
            const iframeWindow = this.iframe.contentWindow;
            if (iframeWindow?.HTMLCS === undefined) {
                reject(new Error('HTML CodeSniffer not available in iframe'));
                return;
            }
            const onDone = () => {
                const messages = iframeWindow.HTMLCS?.getMessages() ?? [];
                resolve(messages);
            };
            // HTMLCS only invokes the completion callback if `callback instanceof Function`
            // is true, checked against its own realm's Function constructor. A callback
            // created in the parent window fails that check silently (no error, no
            // console output), so the scan hangs forever. Building the callback with the
            // iframe's own Function constructor makes it pass that check.
            const callback = iframeWindow.Function('cb', 'return function () { cb(); };')(onDone);
            HtmlCsEngine.completeTranslation(iframeWindow, this.language);
            // HTMLCS ignores a language it ships no translation for and stays English.
            iframeWindow.HTMLCS.process(HtmlCsEngine.STANDARD, iframeWindow.document, callback, undefined, this.language);
        });
    }
    // The bundled translations are partial: a missing key makes HTMLCS return undefined as message text, which
    // breaks rendering and, for some sniffs, HTMLCS itself. Missing keys fall back to the English text.
    static completeTranslation(iframeWindow, language) {
        const english = iframeWindow.translation?.['en'];
        const target = iframeWindow.translation?.[language];
        if (english === undefined || target === undefined || target === english) {
            return;
        }
        for (const [key, text] of Object.entries(english)) {
            target[key] ?? (target[key] = text);
        }
    }
    normalizeMessages(messages, type) {
        return messages
            .filter((msg) => msg.type === type)
            .map((msg) => ({
            id: msg.code,
            impact: type === 1 ? 'serious' : 'moderate',
            description: msg.msg,
            help: msg.msg,
            helpUrl: `https://squizlabs.github.io/HTML_CodeSniffer/Standards/WCAG2/`,
            tags: ['wcag2aa'],
            nodes: [
                {
                    html: msg.element.outerHTML ?? '',
                    target: [msg.element.tagName.toLowerCase()],
                    ...resolveContentMatch(msg.code, msg.element, this.contentFactsIndex),
                },
            ],
        }));
    }
}
HtmlCsEngine.STANDARD = 'WCAG2AA';

const IMPACTS = ['minor', 'moderate', 'serious', 'critical'];
function isObject(value) {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}
function isStringArray(value) {
    return Array.isArray(value) && value.every((item) => typeof item === 'string');
}
function isRecordReference(value) {
    return (isObject(value) &&
        typeof value['table'] === 'string' &&
        /^[a-z0-9_]+$/.test(value['table']) &&
        Number.isInteger(value['uid']) &&
        value['uid'] > 0);
}
function isIssueNode(node) {
    return (isObject(node) &&
        typeof node['html'] === 'string' &&
        isStringArray(node['target']) &&
        (node['contentElementUid'] === undefined || typeof node['contentElementUid'] === 'number') &&
        (node['dataAvailable'] === undefined || typeof node['dataAvailable'] === 'boolean') &&
        (node['record'] === undefined || isRecordReference(node['record'])));
}
// The renderer escapes these values without guarding their type and links helpUrl,
// so anything it could choke on or that could inject a script link is rejected here.
function isIssue(entry) {
    return (isObject(entry) &&
        typeof entry['id'] === 'string' &&
        typeof entry['impact'] === 'string' &&
        IMPACTS.includes(entry['impact']) &&
        typeof entry['description'] === 'string' &&
        typeof entry['help'] === 'string' &&
        typeof entry['helpUrl'] === 'string' &&
        (entry['helpUrl'] === '' || /^https?:\/\//.test(entry['helpUrl'])) &&
        isStringArray(entry['tags']) &&
        Array.isArray(entry['nodes']) &&
        entry['nodes'].every(isIssueNode));
}
function isIssueList(body) {
    return Array.isArray(body) && body.every(isIssue);
}
class IssueProviderClient {
    async fetchAll(providers, timeoutMs = 15000) {
        const identifiers = Object.keys(providers);
        const outcomes = await Promise.all(identifiers.map((identifier) => this.fetchOne(providers[identifier], timeoutMs)));
        const result = { issues: [], failed: [] };
        outcomes.forEach((issues, index) => {
            if (issues === null) {
                result.failed.push(identifiers[index]);
            }
            else {
                result.issues.push(...issues);
            }
        });
        return result;
    }
    // A broken provider must never break the scan, so every failure collapses to null.
    async fetchOne(url, timeoutMs) {
        const controller = new AbortController();
        const timer = window.setTimeout(() => controller.abort(), timeoutMs);
        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });
            if (!response.ok) {
                return null;
            }
            const body = await response.json();
            return isIssueList(body) ? body : null;
        }
        catch {
            return null;
        }
        finally {
            window.clearTimeout(timer);
        }
    }
}

/**
 * The rules for an image without alt text, which the image data checks report from the stored data. axe reports both
 * as engine findings; with HTML CodeSniffer the decorative rule is an own check.
 */
const MISSING_ALT_TEXT_RULES = ['image-alt', 'a11y-img-alt-empty-not-decorative'];
/** The images the providers reported, as content element uid and stored file name. */
function reportedImages(issues) {
    const images = new Set();
    for (const node of issues.flatMap((issue) => issue.nodes)) {
        const fileName = node.imageCheck?.fileName;
        if (node.contentElementUid !== undefined && typeof fileName === 'string' && fileName !== '') {
            images.add(`${node.contentElementUid}:${fileName}`);
        }
    }
    return images;
}
// A node of a replaced rule is only dropped when its stored texts carry the defect and a provider reported a finding
// for the same image, so the image is listed there. Any finding of the image counts, the rules of the two checks
// do not map onto each other. Images without a content element, template defects and images the provider did not
// report, e.g. because its heuristics are narrower or its report is incomplete, stay with the own rule.
function isReportedByProvider(node, reported) {
    return (node.contentElementUid !== undefined &&
        node.dataAvailable === false &&
        node.fileName !== undefined &&
        reported.has(`${node.contentElementUid}:${node.fileName}`));
}
function withoutProviderNodes(issues, replaced, reported) {
    return issues.flatMap((issue) => {
        if (!replaced.includes(issue.id)) {
            return [issue];
        }
        const nodes = issue.nodes.filter((node) => !isReportedByProvider(node, reported));
        return nodes.length === 0 ? [] : [{ ...issue, nodes }];
    });
}
function withoutImagesMissingAltText(issues, reported) {
    return issues.flatMap((issue) => {
        if (!MISSING_ALT_TEXT_RULES.includes(issue.id)) {
            return [issue];
        }
        const nodes = issue.nodes.filter((node) => !isReportedByProvider(node, reported));
        if (nodes.length === issue.nodes.length) {
            return [issue];
        }
        return nodes.length === 0 ? [] : [{ ...issue, nodes }];
    });
}
// A replaced rule is only reduced when its provider delivered, so a failing provider never leaves the images
// unchecked. Replacements only reach the own image rules: engine findings and provider issues are kept even when
// they share a rule id. An image without alt text is the exception, as the scan and the image data report it
// whatever the replacements: the image data keeps the finding, with the file and the language of the reference.
function mergeScanSources(engineResult, ownIssues, provided, replacedRules) {
    const replaced = Object.entries(replacedRules)
        .filter(([, providerIdentifier]) => !provided.failed.includes(providerIdentifier))
        .map(([ruleId]) => ruleId);
    const reported = reportedImages(provided.issues);
    return {
        ...engineResult,
        violations: [
            ...withoutImagesMissingAltText(engineResult.violations, reported),
            ...withoutProviderNodes(withoutImagesMissingAltText(ownIssues, reported), replaced, reported),
            ...provided.issues,
        ],
        failedProviders: provided.failed,
    };
}

/** The preview of the page answered with an error page; its findings would not be the page's. */
class PreviewErrorResponse extends Error {
    constructor(status) {
        super(`The preview answered with HTTP status ${status}.`);
        this.status = status;
        this.name = 'PreviewErrorResponse';
    }
}
/**
 * Rejects a preview that answered with anything but a success status, read from the navigation timing of the frame.
 * A browser without the navigation timing or its response status reports none or 0, and the preview is scanned.
 */
function assertPreviewAnswered(iframe) {
    const performance = iframe.contentWindow?.performance;
    if (typeof performance?.getEntriesByType !== 'function') {
        return;
    }
    const [entry] = performance.getEntriesByType('navigation');
    const status = entry?.responseStatus;
    if (typeof status === 'number' && status > 0 && (status < 200 || status >= 300)) {
        throw new PreviewErrorResponse(status);
    }
}

/**
 * Takes the badge out that the core adds to a preview of the frontend (`#typo3-preview-info`): to a page in a
 * workspace, and to a hidden or access restricted page in the live workspace. It is not part of the page, and every
 * check would report it. Call it on the loaded scan copy of the page, before any check runs.
 */
function removeCorePreviewNotice(page) {
    page.getElementById('typo3-preview-info')?.remove();
}

/**
 * The size the page is laid out at for the scan. Contrast, target size and overlap depend on the layout, so the scan
 * sees the page at a common desktop size, as visitors do.
 */
const SCAN_VIEWPORT = { width: 1280, height: 800 };
/**
 * The hidden frame the page is scanned in: at the size of SCAN_VIEWPORT, but outside the visible area of the backend
 * and out of the accessibility tree and the tab order.
 */
function createScanFrame(previewUri, title) {
    const iframe = document.createElement('iframe');
    iframe.src = previewUri;
    iframe.style.cssText = `position:absolute;width:${SCAN_VIEWPORT.width}px;height:${SCAN_VIEWPORT.height}px;left:-10000px;top:0;`;
    iframe.setAttribute('aria-hidden', 'true');
    iframe.setAttribute('tabindex', '-1');
    iframe.title = title;
    return iframe;
}

class ScanRunner {
    async run(settings, engine) {
        const iframe = createScanFrame(settings.previewUri, Typo3Backend.getLabel('module.scanPreviewTitle'));
        document.body.appendChild(iframe);
        const providerFetch = new IssueProviderClient().fetchAll(settings.issueProviders);
        try {
            await this.waitForLoad(iframe);
            assertPreviewAnswered(iframe);
            if (iframe.contentDocument !== null) {
                removeCorePreviewNotice(iframe.contentDocument);
            }
            const contentFactsIndex = buildContentFactsIndex(settings.contentFacts);
            const scanEngine = engine === 'axe'
                ? new AxeEngine(iframe, settings.axeJsUrl, contentFactsIndex, settings.axeLocaleUrl)
                : new HtmlCsEngine(iframe, settings.htmlcsJsUrl, contentFactsIndex, settings.htmlcsLanguage);
            const result = await scanEngine.run();
            const iframeDocument = iframe.contentDocument;
            const resolveLabel = (key) => Typo3Backend.getLabel(key);
            const ownIssues = iframeDocument !== null ? new ImageRulesCheck(resolveLabel).run(iframeDocument, contentFactsIndex) : [];
            // axe carries the decorative rules itself (AxeEngine); HTML CodeSniffer has no custom rules.
            if (engine === 'htmlcs' && iframeDocument !== null) {
                ownIssues.push(...new DecorativeImageCheck(resolveLabel).run(iframeDocument, contentFactsIndex));
            }
            const provided = await providerFetch;
            const decorativeImages = iframeDocument !== null ? collectDecorativeImages(iframeDocument, contentFactsIndex) : [];
            return { ...mergeScanSources(result, ownIssues, provided, settings.replacedRules), decorativeImages };
        }
        finally {
            iframe.remove();
        }
    }
    waitForLoad(iframe) {
        return new Promise((resolve, reject) => {
            const timeout = window.setTimeout(() => reject(new Error('Iframe load timeout after 30s')), 30000);
            iframe.addEventListener('load', () => {
                window.clearTimeout(timeout);
                resolve();
            }, { once: true });
            iframe.addEventListener('error', () => {
                window.clearTimeout(timeout);
                reject(new Error('Iframe failed to load'));
            }, { once: true });
        });
    }
}

class ModuleSettingsReader {
    read() {
        const appEl = document.getElementById('a11y-app');
        if (appEl === null) {
            return null;
        }
        return {
            pageUid: parseInt(appEl.dataset['pageUid'] ?? '0', 10),
            previewUri: appEl.dataset['previewUri'] ?? '',
            contentMetadata: JSON.parse(appEl.dataset['contentMetadata'] ?? '[]'),
            contentFacts: JSON.parse(appEl.dataset['contentFacts'] ?? '{}'),
            axeJsUrl: appEl.dataset['axeJsUrl'] ?? '',
            axeLocaleUrl: appEl.dataset['axeLocaleUrl'] ?? '',
            htmlcsJsUrl: appEl.dataset['htmlcsJsUrl'] ?? '',
            htmlcsLanguage: appEl.dataset['htmlcsLanguage'] || 'en',
            classificationRules: Typo3Backend.getClassificationRules(),
            issueProviders: JSON.parse(appEl.dataset['issueProviders'] ?? '{}'),
            replacedRules: JSON.parse(appEl.dataset['replacedRules'] ?? '{}'),
        };
    }
}

class ViolationClassifier {
    constructor(rules) {
        this.rules = rules;
    }
    classify(violation) {
        const rule = this.rules[violation.id];
        // Whoever writes the markup of a raw HTML element answers for all of it, whatever the rule.
        const rawMarkup = rule?.pageLevel === true ? undefined : violation.nodes.find((node) => node.rawMarkup === true);
        if (rawMarkup?.contentElementUid !== undefined) {
            return {
                responsibility: 'editor',
                hint: Typo3Backend.getLabel('hint.raw-html'),
                contentElementUid: rawMarkup.contentElementUid,
                ...(rawMarkup.record !== undefined ? { record: rawMarkup.record } : {}),
            };
        }
        if (rule === undefined) {
            return { responsibility: 'unknown', hint: Typo3Backend.getLabel('hint.unclassified') };
        }
        if (rule.responsibility !== 'editor') {
            return { responsibility: 'developer', hint: rule.hint };
        }
        // A finding without nodes, or of a rule judging the whole page, cannot be attributed to a template, so the
        // rule's own responsibility decides (e.g. the image check's "incomplete" marker or a missing h1, which an
        // editor has to see).
        if (violation.nodes.length === 0 || rule.pageLevel === true) {
            return { responsibility: 'editor', hint: rule.hint };
        }
        const match = violation.nodes.find((node) => node.contentElementUid !== undefined);
        if (match?.contentElementUid === undefined || match.dataAvailable === true) {
            return { responsibility: 'developer', hint: rule.developerHint ?? rule.hint };
        }
        return {
            responsibility: 'editor',
            hint: rule.hint,
            contentElementUid: match.contentElementUid,
            ...(match.record !== undefined ? { record: match.record } : {}),
        };
    }
}

const OTHER_LANGUAGES_ISSUE_ID = 'image-check/other-languages';
class A11yModule {
    constructor() {
        this.settingsReader = new ModuleSettingsReader();
        this.filterController = new FilterController();
        this.viewTabController = new ViewTabController(this.filterController);
        this.scanRunner = new ScanRunner();
    }
    initialize() {
        const settings = this.settingsReader.read();
        if (settings === null || settings.pageUid === 0) {
            return;
        }
        const resultsContainer = document.getElementById('a11y-results');
        const scanButton = document.getElementById('a11y-scan-button');
        const engineSelect = document.getElementById('a11y-engine-select');
        if (resultsContainer === null || scanButton === null) {
            return;
        }
        if (settings.previewUri === '') {
            StatusView.showError(resultsContainer, Typo3Backend.getLabel('module.error.noPreview'));
            return;
        }
        // The state of the scan as an attribute: the button is enabled before the first scan has started, so it does
        // not tell a finished scan from one that has not begun. The run counts up, so a second scan can be told apart.
        const app = document.getElementById('a11y-app');
        let scanRun = 0;
        const markScan = (state) => {
            app?.setAttribute('data-scan-run', String(scanRun));
            app?.setAttribute('data-scan-state', state);
        };
        const executeScan = async () => {
            const engine = (engineSelect?.value ?? 'axe');
            scanButton.setAttribute('disabled', 'disabled');
            scanRun++;
            markScan('running');
            this.showOtherLanguages(null);
            StatusView.showLoading(resultsContainer);
            try {
                const result = await this.scanRunner.run(settings, engine);
                const classifier = new ViolationClassifier(settings.classificationRules);
                const visibleResult = this.takeOutNotes(result);
                new ResultsRenderer(classifier, this.filterController).render(resultsContainer, visibleResult);
                markScan('done');
                document.dispatchEvent(new CustomEvent('a11y-by-default:scan-finished', { detail: { pageUid: settings.pageUid, result } }));
            }
            catch (error) {
                markScan('failed');
                this.showOtherLanguages(null);
                if (error instanceof PreviewErrorResponse) {
                    StatusView.showError(resultsContainer, Typo3Backend.getLabel('module.error.previewStatus').replace('{0}', String(error.status)));
                }
                else {
                    StatusView.showError(resultsContainer, Typo3Backend.getLabel('module.error.scanFailed'), error instanceof Error ? error.message : '');
                }
            }
            finally {
                scanButton.removeAttribute('disabled');
            }
        };
        this.filterController.bindSeverityToggles(resultsContainer);
        this.viewTabController.bind(resultsContainer);
        scanButton.addEventListener('click', executeScan);
        executeScan();
    }
    /**
     * The note of the image data provider tells how many findings are in other languages than the scanned one. It is
     * no finding: it is shown beside the list, not in it.
     */
    takeOutNotes(result) {
        const isNote = (issue) => issue.note === true;
        const note = result.violations.find((issue) => issue.id === OTHER_LANGUAGES_ISSUE_ID);
        this.showOtherLanguages(note !== undefined && (note.count ?? 0) > 0 ? note.description : null);
        return { ...result, violations: result.violations.filter((issue) => !isNote(issue)) };
    }
    showOtherLanguages(text) {
        const element = document.getElementById('a11y-other-languages');
        if (element === null) {
            return;
        }
        element.textContent = text ?? '';
        element.hidden = text === null;
    }
}
function initialize() {
    new A11yModule().initialize();
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initialize);
}
else {
    initialize();
}

export { A11yModule, initialize };
//# sourceMappingURL=a11y-module.js.map
