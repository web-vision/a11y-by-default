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
function severityBadgeClass(impact) {
    const color = severityColor(impact);
    return isCustomColor(color) ? color : `text-bg-${color}`;
}

/** Same values as `AccessibilityIssueMapper` and `ImageCheckScanSettingsListener` in PHP. */
const IMAGE_RULE_PREFIX = 'image-check/';
const INCOMPLETE_ISSUE_ID = 'image-check/incomplete';
const OTHER_LANGUAGES_ISSUE_ID = 'image-check/other-languages';
const PROVIDER_IDENTIFIER = 'image-check';
function severityRank(impact) {
    const rank = SEVERITY_LEVELS.indexOf(impact);
    return rank === -1 ? SEVERITY_LEVELS.length : rank;
}
function toFinding(issue, node) {
    const display = node.imageCheck ?? {};
    return {
        impact: issue.impact,
        message: display.message ?? issue.description,
        fileName: display.fileName ?? '',
        language: display.language ?? '',
        hidden: display.hidden === true,
        fromDefaultLanguage: display.fromDefaultLanguage === true,
        editable: display.editable === true,
        contentElementUid: node.contentElementUid ?? 0,
        contentElement: display.contentElement ?? '',
        item: display.item ?? '',
        record: node.record,
    };
}
/**
 * Only the findings of the image data. The server has limited them to the languages the page module shows, so
 * there is nothing to filter here. Decorative images are no findings and never reach the scan result as
 * violations, so they count in neither list nor header.
 */
function buildImageFindingsModel(result) {
    const findings = [];
    let incomplete = false;
    let otherLanguages = 0;
    for (const issue of result.violations) {
        if (!issue.id.startsWith(IMAGE_RULE_PREFIX)) {
            continue;
        }
        if (issue.id === INCOMPLETE_ISSUE_ID) {
            incomplete = true;
            continue;
        }
        if (issue.id === OTHER_LANGUAGES_ISSUE_ID) {
            otherLanguages = Number.isInteger(issue.count) && issue.count > 0 ? issue.count : 0;
            continue;
        }
        findings.push(...issue.nodes.map((node) => toFinding(issue, node)));
    }
    const byElement = new Map();
    for (const finding of [...findings].sort((a, b) => severityRank(a.impact) - severityRank(b.impact))) {
        const group = byElement.get(finding.contentElementUid) ?? {
            contentElementUid: finding.contentElementUid,
            contentElement: finding.contentElement,
            findings: [],
        };
        group.findings.push(finding);
        byElement.set(finding.contentElementUid, group);
    }
    return {
        groups: [...byElement.values()],
        count: findings.length,
        severalLanguages: new Set(findings.map((finding) => finding.language)).size > 1,
        incomplete,
        otherLanguages,
        providerFailed: result.failedProviders.includes(PROVIDER_IDENTIFIER),
    };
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

class Html {
    static escape(value) {
        return value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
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

const lll$1 = (key) => Typo3Backend.getLabel(key);
// Colour is never the only carrier of the severity: the badge names it and has an icon.
function severityIcon(impact) {
    return impact === 'minor' ? 'status-dialog-information' : 'status-dialog-warning';
}
function renderFinding(finding, showLanguage) {
    const editLink = finding.editable ? ContentElementEditLink.build(finding.contentElementUid, finding.record) : '';
    const hidden = finding.hidden ? ` (${Html.escape(lll$1('panel.hidden'))})` : '';
    const fromDefaultLanguage = finding.fromDefaultLanguage ? ` (${Html.escape(lll$1('panel.fromDefaultLanguage'))})` : '';
    const file = finding.fileName !== ''
        ? `<span class="text-body-secondary small d-block">${Html.escape(lll$1('list.file').replace('%s', () => finding.fileName))}</span>`
        : '';
    const language = showLanguage && finding.language !== ''
        ? `<span class="text-body-secondary small d-block">${Html.escape(lll$1('list.language').replace('%s', () => finding.language))}</span>`
        : '';
    return `<li class="d-flex gap-2 align-items-start flex-wrap mb-2">
      <span class="badge ${severityBadgeClass(finding.impact)}"><typo3-backend-icon identifier="${severityIcon(finding.impact)}" size="small" aria-hidden="true"></typo3-backend-icon> ${Html.escape(lll$1(`module.filters.severity.${finding.impact}`))}</span>
      <span class="flex-grow-1">${Html.escape(finding.message)}${hidden}${fromDefaultLanguage}${file}${language}</span>
      ${editLink}
    </li>`;
}
function renderGroup(group, showLanguage) {
    const first = group.findings[0];
    const title = group.contentElementUid > 0 && group.contentElement !== ''
        ? lll$1('list.element').replace('%s', () => group.contentElement)
        : lll$1('list.element.other');
    const item = first !== undefined && first.item !== '' ? ` – ${first.item}` : '';
    return `<li class="mb-3">
      <h3 class="h6">${Html.escape(title)}${Html.escape(item)}</h3>
      <ul class="list-unstyled mb-0">${group.findings.map((finding) => renderFinding(finding, showLanguage)).join('')}</ul>
    </li>`;
}
/**
 * The failure notices come first: a list that hides them next to some findings would make the page look
 * better than it is.
 */
function renderImageFindings(model) {
    const notices = [];
    if (model.providerFailed) {
        notices.push(lll$1('list.loadFailed'));
    }
    if (model.incomplete) {
        notices.push(lll$1('panel.incomplete'));
    }
    const noticeHtml = notices.map((text) => `<p class="text-danger fw-bold">${Html.escape(text)}</p>`).join('');
    const empty = model.count === 0 && notices.length === 0 ? `<p class="mb-0">${Html.escape(lll$1('list.empty'))}</p>` : '';
    const list = model.groups.length > 0
        ? `<ul class="list-unstyled mb-0">${model.groups.map((group) => renderGroup(group, model.severalLanguages)).join('')}</ul>`
        : '';
    return noticeHtml + empty + list;
}
/**
 * What the footer says about the findings the list leaves out because they are in other languages than the page
 * module shows; empty when there are none.
 */
function otherLanguagesText(model) {
    if (model.otherLanguages <= 0) {
        return '';
    }
    return model.otherLanguages === 1
        ? lll$1('list.otherLanguages.one')
        : lll$1('list.otherLanguages.many').replace('%d', String(model.otherLanguages));
}
function renderScanFailed() {
    return `<p class="text-danger fw-bold mb-0">${Html.escape(lll$1('list.scanFailed'))}</p>`;
}
/**
 * Said in the status region of the summary, which the screen reader already follows.
 */
function statusText(model) {
    return lll$1('list.status').replace('%d', String(model.count));
}
/**
 * The collapsed notice below a content element in the page layout: a count with the severity badges as
 * disclosure button, the findings of the element in the list it opens. The callout has one colour whatever the
 * findings are, the severity is carried by the badges alone. The list has no heading, so the heading levels of
 * the summary (h2, h3) stay as they are.
 */
function renderElementHint(group, expanded) {
    const id = `a11y-element-hint-list-${group.contentElementUid}`;
    const count = group.findings.length;
    const title = count === 1 ? lll$1('elementHint.one') : lll$1('elementHint.many').replace('%d', String(count));
    const counts = new Map();
    for (const finding of group.findings) {
        counts.set(finding.impact, (counts.get(finding.impact) ?? 0) + 1);
    }
    const badges = [...counts.entries()]
        .map(([impact, number]) => `<span class="badge ${severityBadgeClass(impact)}">${number}&times; ${Html.escape(lll$1(`module.filters.severity.${impact}`))}</span>`)
        .join(' ');
    return `<div class="callout callout-warning d-block mt-2 mb-0" data-a11y-element-hint="${group.contentElementUid}">
      <button type="button" class="btn btn-sm btn-default d-inline-flex align-items-center gap-2 flex-wrap text-start" aria-expanded="${expanded ? 'true' : 'false'}" aria-controls="${id}" data-a11y-element-hint-toggle>
        <typo3-backend-icon identifier="${expanded ? 'actions-chevron-up' : 'actions-chevron-down'}" size="small" aria-hidden="true"></typo3-backend-icon>
        <strong>${Html.escape(title)}</strong>
        <span class="d-inline-flex gap-1 flex-wrap">${badges}</span>
      </button>
      <ul id="${id}" class="list-unstyled mt-2 mb-0"${expanded ? '' : ' hidden'}>${group.findings.map((finding) => renderFinding(finding, false)).join('')}</ul>
    </div>`;
}

const CONTAINER = '[data-a11y-image-findings]';
function findContainer(pageUid) {
    const container = document.querySelector(CONTAINER);
    if (container === null || Number(container.dataset['pageUid']) !== Number(pageUid)) {
        return null;
    }
    return container;
}
function fill(container, html) {
    const body = container.querySelector('[data-a11y-image-findings-body]');
    if (body !== null) {
        body.innerHTML = html;
    }
    container.setAttribute('aria-busy', 'false');
}
function showOtherLanguages(container, model) {
    const note = container.querySelector('[data-a11y-image-findings-other-languages]');
    if (note !== null) {
        note.textContent = otherLanguagesText(model);
        note.hidden = model.otherLanguages <= 0;
    }
}
const lll = (key) => Typo3Backend.getLabel(key);
/** Same value as `ImageCheckScanSettingsListener::PROVIDER_IDENTIFIER` in PHP. */
const PROVIDER = 'image-check';
let rechecking = false;
function recheckButton(container) {
    return container.querySelector('[data-a11y-image-findings-recheck]');
}
/**
 * A disabled button would lose the focus the moment it is pressed, so it is only marked as disabled and
 * ignores clicks while it is.
 */
function setRecheckState(container, state) {
    const button = recheckButton(container);
    if (button === null) {
        return;
    }
    const inactive = state !== 'ready';
    button.setAttribute('aria-disabled', inactive ? 'true' : 'false');
    button.classList.toggle('disabled', inactive);
    const label = button.querySelector('[data-a11y-image-findings-recheck-label]');
    if (label !== null) {
        label.textContent = (state === 'busy' ? button.dataset['labelBusy'] : button.dataset['labelIdle']) ?? '';
    }
}
function announce(container, text) {
    const live = container.querySelector('[data-a11y-image-findings-live]');
    if (live !== null) {
        live.textContent = text;
    }
}
/**
 * One notice per content element, appended to the frame the page module draws around every element, whatever
 * its preview renderer. What the editor opened or focused stays so after the lists are rebuilt.
 */
function renderElementHints(model) {
    const expanded = new Set();
    let focused = null;
    document.querySelectorAll('[data-a11y-element-hint]').forEach((hint) => {
        const uid = hint.dataset['a11yElementHint'] ?? '';
        if (hint.querySelector('[data-a11y-element-hint-toggle]')?.getAttribute('aria-expanded') === 'true') {
            expanded.add(uid);
        }
        if (hint.contains(document.activeElement)) {
            focused = uid;
        }
        hint.remove();
    });
    for (const group of model.groups) {
        if (group.contentElementUid <= 0) {
            continue;
        }
        const frame = document.querySelector(`#element-tt_content-${group.contentElementUid} .t3-page-ce-element`);
        if (frame === null) {
            continue;
        }
        const uid = String(group.contentElementUid);
        frame.insertAdjacentHTML('beforeend', renderElementHint(group, expanded.has(uid)));
        const hint = frame.querySelector(`[data-a11y-element-hint="${uid}"]`);
        const toggle = hint?.querySelector('[data-a11y-element-hint-toggle]') ?? null;
        const list = hint?.querySelector('ul') ?? null;
        toggle?.addEventListener('click', () => {
            const open = toggle.getAttribute('aria-expanded') !== 'true';
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (list !== null) {
                list.hidden = !open;
            }
            toggle
                .querySelector('typo3-backend-icon')
                ?.setAttribute('identifier', open ? 'actions-chevron-up' : 'actions-chevron-down');
        });
        if (focused === uid) {
            toggle?.focus();
        }
    }
}
function onScanFinished(detail) {
    if (detail === undefined || detail === null || detail.result === undefined) {
        return;
    }
    const container = findContainer(detail.pageUid);
    if (container === null) {
        return;
    }
    const model = buildImageFindingsModel(detail.result);
    fill(container, renderImageFindings(model));
    showOtherLanguages(container, model);
    renderElementHints(model);
    setRecheckState(container, 'ready');
    if (rechecking) {
        // The summary has written its own status already; the result of the button is said in the region next to it.
        rechecking = false;
        announce(container, model.providerFailed ? lll('recheck.failed') : lll('recheck.done').replace('%d', String(model.count)));
        return;
    }
    // The event comes after the summary has written its status, so this is announced as an addition to it.
    const status = document.querySelector('[data-a11y-summary-status]');
    if (status !== null) {
        status.querySelector('[data-a11y-image-findings-status]')?.remove();
        const announcement = document.createElement('span');
        announcement.className = 'visually-hidden';
        announcement.dataset['a11yImageFindingsStatus'] = '';
        announcement.textContent = statusText(model);
        status.append(announcement);
    }
}
function onScanFailed(detail) {
    const container = detail === undefined || detail === null ? null : findContainer(detail.pageUid);
    if (container === null) {
        return;
    }
    if (rechecking) {
        // The list the editor sees is still the last good one, so it stays.
        rechecking = false;
        container.setAttribute('aria-busy', 'false');
        setRecheckState(container, 'unavailable');
        announce(container, lll('recheck.failed'));
        return;
    }
    fill(container, renderScanFailed());
    const note = container.querySelector('[data-a11y-image-findings-other-languages]');
    if (note !== null) {
        note.hidden = true;
    }
    setRecheckState(container, 'unavailable');
}
/**
 * Fetches the image data of the page again. The summary does the work, it owns the scan result, and answers
 * with the same events as after the scan.
 */
function onRecheck(container) {
    const button = recheckButton(container);
    if (rechecking || button === null || button.getAttribute('aria-disabled') === 'true') {
        return;
    }
    rechecking = true;
    container.setAttribute('aria-busy', 'true');
    setRecheckState(container, 'busy');
    announce(container, '');
    document.dispatchEvent(new CustomEvent('a11y-by-default:recheck-provider', {
        detail: { pageUid: Number(container.dataset['pageUid']), identifier: PROVIDER },
    }));
}
function bindRecheck() {
    const container = document.querySelector(CONTAINER);
    if (container !== null) {
        recheckButton(container)?.addEventListener('click', () => onRecheck(container));
    }
}
document.addEventListener('a11y-by-default:scan-finished', (event) => onScanFinished(event.detail));
document.addEventListener('a11y-by-default:scan-failed', (event) => onScanFailed(event.detail));
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindRecheck);
}
else {
    bindRecheck();
}

export { onRecheck, onScanFailed, onScanFinished, renderElementHints };
//# sourceMappingURL=image-findings.js.map
