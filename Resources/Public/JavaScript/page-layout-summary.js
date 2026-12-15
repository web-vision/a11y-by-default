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

/**
 * The header cell of a language column in the language comparison view of the page module. TYPO3 13.4 and 14.3
 * draw it with the same class and attribute, and the drag and drop of the page module reads the language of a
 * column from the same cell.
 */
function findColumnHeader(language) {
    return document.querySelector(`.t3-page-column-lang-name[data-language-uid="${language}"]`);
}
/**
 * Moves the summary of a language into the header of its column, below what the page module shows there.
 * Without the column (changed markup, a view built by another extension) the summary stays where it was
 * rendered, above the page, and keeps the heading that names its language.
 */
function placeInColumn(summary, language) {
    const header = findColumnHeader(language);
    if (header === null) {
        return false;
    }
    if (summary.parentElement !== header) {
        header.append(summary);
    }
    summary.classList.add('mt-2');
    summary.dataset['a11yInColumn'] = '';
    // The column header names the language already.
    summary.querySelector('[data-a11y-summary-language]')?.setAttribute('hidden', '');
    return true;
}

const IMPACTS$1 = ['minor', 'moderate', 'serious', 'critical'];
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
        IMPACTS$1.includes(entry['impact']) &&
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

/**
 * Takes the badge out that the core adds to a preview of the frontend (`#typo3-preview-info`): to a page in a
 * workspace, and to a hidden or access restricted page in the live workspace. It is not part of the page, and every
 * check would report it. Call it on the loaded scan copy of the page, before any check runs.
 */
function removeCorePreviewNotice(page) {
    page.getElementById('typo3-preview-info')?.remove();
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
 * Swaps what one provider delivered for a fresh fetch and leaves every other provider untouched. The issues of a
 * provider carry its identifier and a slash as prefix of their rule id (`image-check/missing-alt-text`), the same
 * convention the list of that provider relies on. A failed fetch drops the old issues too: keeping them would
 * show the numbers of a state that may not exist any more.
 */
function replaceProviderIssues(previous, identifier, fetched) {
    const prefix = `${identifier}/`;
    return {
        issues: [...previous.issues.filter((issue) => !issue.id.startsWith(prefix)), ...fetched.issues],
        failed: [...previous.failed.filter((failed) => failed !== identifier), ...fetched.failed],
    };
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

const SUMMARY = '#a11y-page-summary-app, [data-a11y-page-summary]';
/**
 * Every summary of the page module: the one above the page, or one per language column of the language
 * comparison view.
 */
function summaryElements() {
    return [...document.querySelectorAll(SUMMARY)];
}
function readLanguage(value) {
    return value !== undefined && /^\d+$/.test(value) ? parseInt(value, 10) : null;
}
/**
 * @param appEl the summary to read; without it the first summary of the page
 */
function readSettings(appEl = summaryElements()[0] ?? null) {
    if (appEl === null) {
        return null;
    }
    return {
        language: readLanguage(appEl.dataset['language']),
        languageTitle: appEl.dataset['languageTitle'] ?? '',
        pageUid: parseInt(appEl.dataset['pageUid'] ?? '0', 10),
        previewUri: appEl.dataset['previewUri'] ?? '',
        axeJsUrl: appEl.dataset['axeJsUrl'] ?? '',
        axeLocaleUrl: appEl.dataset['axeLocaleUrl'] ?? '',
        moduleUrl: appEl.dataset['moduleUrl'] ?? '',
        contentFacts: JSON.parse(appEl.dataset['contentFacts'] ?? '{}'),
        classificationRules: JSON.parse(appEl.dataset['classificationRules'] ?? '{}'),
        hasDeveloperCornerAccess: appEl.dataset['hasDeveloperCornerAccess'] === '1',
        issueProviders: JSON.parse(appEl.dataset['issueProviders'] ?? '{}'),
        replacedRules: JSON.parse(appEl.dataset['replacedRules'] ?? '{}'),
    };
}
// Editors without developer corner access must only see issues they can actually
// act on in this summary — developer-only (and unclassified) findings are hidden,
// mirroring the view-tab filtering in the full module (see FilterController).
function filterForAccess(issues, classifier, hasDeveloperCornerAccess) {
    if (hasDeveloperCornerAccess) {
        return issues;
    }
    return issues.filter((issue) => classifier.classify(issue).responsibility === 'editor');
}
/**
 * The findings the editor has to fix, whatever the access of the user: the lists in the details show them to
 * everyone. Notes of issue providers are no findings.
 */
function editorFindings(issues, classifier) {
    return issues.flatMap((issue) => {
        if (issue.note === true) {
            return [];
        }
        const classification = classifier.classify(issue);
        return classification.responsibility === 'editor' ? [{ issue, classification }] : [];
    });
}
const lll = (key) => Typo3Backend.getLabel(key);
const CALLOUT_VARIANTS = ['callout-info', 'callout-success', 'callout-warning', 'callout-danger', 'callout-notice'];
/**
 * In the summary frame (PageLayout/Summary.html) the scan only fills the status area
 * and colours the frame, so partials other extensions injected into the details stay.
 * Without the frame the container is replaced as a whole.
 */
function writeSummary(container, html) {
    const frame = container.querySelector('[data-a11y-summary]');
    const status = container.querySelector('[data-a11y-summary-status]');
    if (frame === null || status === null) {
        container.innerHTML = html;
        return;
    }
    writeStatus(frame, status, html);
    // Several summaries speak through status regions of their own, so each says which language it is about.
    const languageTitle = container.dataset['languageTitle'] ?? '';
    if (languageTitle !== '') {
        const prefix = document.createElement('span');
        prefix.className = 'visually-hidden';
        prefix.dataset['a11ySummaryStatusLanguage'] = '';
        prefix.textContent = `${languageTitle}: `;
        status.prepend(prefix);
    }
}
function writeStatus(frame, status, html) {
    const template = document.createElement('template');
    template.innerHTML = html;
    const callouts = [...template.content.querySelectorAll('.callout')];
    if (callouts.length === 0) {
        status.innerHTML = html;
        return;
    }
    const variant = [...callouts[0].classList].find((name) => CALLOUT_VARIANTS.includes(name)) ?? 'callout-info';
    frame.classList.remove(...CALLOUT_VARIANTS);
    frame.classList.add(variant);
    status.replaceChildren(...callouts.map((callout) => {
        const body = callout.querySelector('.callout-body') ?? callout;
        const part = document.createElement('div');
        part.className = body.className.replace('callout-body', '').trim();
        part.innerHTML = body.innerHTML;
        return part;
    }));
}
/**
 * The toggle only exists when an extension injected a partial into the details.
 */
function bindDetailsToggle(container) {
    const toggle = container.querySelector('[data-a11y-summary-toggle]');
    const details = container.querySelector('[data-a11y-summary-details]');
    if (toggle === null || details === null) {
        return;
    }
    toggle.addEventListener('click', () => {
        const open = toggle.getAttribute('aria-expanded') !== 'true';
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        details.hidden = !open;
        const label = toggle.querySelector('[data-a11y-summary-toggle-label]');
        if (label !== null) {
            label.textContent = (open ? toggle.dataset['labelHide'] : toggle.dataset['labelShow']) ?? '';
        }
        toggle
            .querySelector('typo3-backend-icon')
            ?.setAttribute('identifier', open ? 'actions-chevron-up' : 'actions-chevron-down');
    });
}
const IMPACTS = SEVERITY_LEVELS;
function isCount(value) {
    return Number.isInteger(value) && value >= 0;
}
/**
 * The event comes from another extension, so a report is used only when every number
 * is a non-negative integer and every impact is known; otherwise it is ignored.
 */
function readReportedCounts(detail) {
    if (typeof detail !== 'object' || detail === null) {
        return null;
    }
    const { counts, needsReview } = detail;
    if (typeof counts !== 'object' || counts === null || Array.isArray(counts) || !isCount(needsReview)) {
        return null;
    }
    const entries = Object.entries(counts);
    if (!entries.every(([impact, count]) => IMPACTS.includes(impact) && isCount(count))) {
        return null;
    }
    return { counts: Object.fromEntries(entries), needsReview };
}
/**
 * Several injected lists show different findings, so the header shows their sum.
 */
function sumReportedCounts(reports) {
    const sum = { counts: {}, needsReview: 0 };
    for (const report of reports) {
        for (const [impact, count] of Object.entries(report.counts)) {
            sum.counts[impact] = (sum.counts[impact] ?? 0) + count;
        }
        sum.needsReview += report.needsReview;
    }
    return sum;
}
function escapeHtml(str) {
    return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}
function showLoading(container) {
    writeSummary(container, `<typo3-backend-progress-bar
        label="${escapeHtml(lll('module.loading'))}">
    </typo3-backend-progress-bar>`);
}
function showError(container, message, detail = '') {
    const detailHtml = detail !== '' ? `<p class="small mb-0" lang="en">${escapeHtml(detail)}</p>` : '';
    writeSummary(container, `<div class="callout callout-danger">
        <div class="callout-body"><p>${escapeHtml(message)}</p>${detailHtml}</div>
    </div>`);
}
function countByImpact(issues) {
    const counts = Object.fromEntries(IMPACTS.map((impact) => [impact, 0]));
    for (const issue of issues) {
        if (issue.impact in counts) {
            counts[issue.impact]++;
        }
    }
    return counts;
}
function renderSummary(container, result, moduleUrl, reported = null) {
    const counts = reported !== null ? { ...countByImpact([]), ...reported.counts } : countByImpact(result.violations);
    const totalViolations = Object.values(counts).reduce((sum, count) => sum + count, 0);
    const totalIncomplete = reported !== null ? reported.needsReview : result.incomplete.length;
    const moduleLink = `<a href="${escapeHtml(moduleUrl)}" class="btn btn-sm btn-default"><typo3-backend-icon identifier="ext-a11y_by_default-check-accessibility" size="small"></typo3-backend-icon> ${escapeHtml(lll('pageHint.label'))}</a>`;
    const failedMessage = result.failedProviders.length > 0
        ? lll('module.results.providerFailed').replace('%s', () => escapeHtml(result.failedProviders.join(', ')))
        : '';
    const failedNotice = failedMessage !== ''
        ? `<div class="callout callout-info${totalViolations + totalIncomplete > 0 ? ' mt-2' : ''}">
            <div class="callout-body d-flex align-items-center gap-3 flex-wrap"><span>${failedMessage}</span>${totalViolations + totalIncomplete === 0 ? moduleLink : ''}</div>
        </div>`
        : '';
    if (totalViolations === 0 && totalIncomplete === 0 && failedNotice !== '') {
        // A provider that failed to load may have reported problems, so "nothing found" would be a false all-clear.
        writeSummary(container, failedNotice);
        return;
    }
    if (totalViolations === 0 && totalIncomplete === 0) {
        writeSummary(container, `<div class="callout callout-success">
            <div class="callout-body d-flex align-items-center gap-3 flex-wrap">
                <span>${escapeHtml(lll('module.results.empty'))}</span>
                ${moduleLink}
            </div>
        </div>`);
        return;
    }
    const violationBadges = Object.entries(counts)
        .filter(([, count]) => count > 0)
        .map(([impact, count]) => `<span class="badge ${severityBadgeClass(impact)}">${count}&times; ${escapeHtml(lll(`module.filters.severity.${impact}`))}</span>`)
        .join(' ');
    const incompleteBadge = totalIncomplete > 0
        ? ` <span class="badge text-bg-secondary">${totalIncomplete}&times; ${escapeHtml(lll('module.results.incomplete'))}</span>`
        : '';
    writeSummary(container, `<div class="callout callout-warning">
        <div class="callout-body d-flex align-items-center gap-3 flex-wrap">
            <span class="d-flex gap-1 flex-wrap">${violationBadges}${incompleteBadge}</span>
            ${moduleLink}
        </div>
    </div>${failedNotice}`);
}
/**
 * Keeps the latest report per list: a list that reports again replaces its own numbers.
 */
class ReportedCountsCollector {
    constructor() {
        this.bySource = new Map();
    }
    record(source, report) {
        this.bySource.set(source, report);
        return sumReportedCounts(this.bySource.values());
    }
}
function scopeOf(settings) {
    return settings.language === null
        ? { pageUid: settings.pageUid }
        : { pageUid: settings.pageUid, language: settings.language };
}
function isInScope(settings, pageUid, language) {
    if (Number(pageUid) !== settings.pageUid) {
        return false;
    }
    return language === undefined || language === null
        ? settings.language === null
        : Number(language) === settings.language;
}
function dispatch(name, detail) {
    document.dispatchEvent(new CustomEvent(`a11y-by-default:${name}`, { detail }));
}
/**
 * One summary with the scan behind it. The state is kept per summary, so the columns of the language comparison
 * view neither share a scan result nor the counts their lists report.
 */
class PageSummary {
    constructor(container) {
        this.container = container;
        /**
         * What the last scan found, kept by source so that one provider can be fetched again without a new scan of
         * the rendered page.
         */
        this.parts = null;
        this.shown = null;
        this.reported = null;
        this.collector = new ReportedCountsCollector();
    }
    /** Read on every use: the attributes are the single source, also when a test or an extension changes them. */
    settings() {
        return readSettings(this.container);
    }
    canScan() {
        const settings = this.settings();
        return settings !== null && settings.pageUid !== 0 && settings.previewUri !== '';
    }
    showLoading() {
        showLoading(this.container);
    }
    /**
     * Until the first list reports, the header shows its own count of the scan result.
     */
    report(source, report) {
        this.reported = this.collector.record(source, report);
        const settings = this.settings();
        if (this.shown !== null && settings !== null) {
            renderSummary(this.container, this.shown, settings.moduleUrl, this.reported);
        }
    }
    async scan() {
        const settings = this.settings();
        if (settings === null || !this.canScan()) {
            return;
        }
        const iframe = createScanFrame(settings.previewUri, lll('module.scanPreviewTitle'));
        document.body.appendChild(iframe);
        const providerFetch = new IssueProviderClient().fetchAll(settings.issueProviders);
        try {
            await new Promise((resolve, reject) => {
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
            assertPreviewAnswered(iframe);
            if (iframe.contentDocument !== null) {
                removeCorePreviewNotice(iframe.contentDocument);
            }
            const contentFactsIndex = buildContentFactsIndex(settings.contentFacts);
            const engine = new AxeEngine(iframe, settings.axeJsUrl, contentFactsIndex, settings.axeLocaleUrl);
            const engineResult = await engine.run();
            const ownIssues = iframe.contentDocument !== null ? new ImageRulesCheck(lll).run(iframe.contentDocument, contentFactsIndex) : [];
            const provided = await providerFetch;
            // The summary always scans with axe, which carries the decorative rules itself (AxeEngine).
            const decorativeImages = iframe.contentDocument !== null ? collectDecorativeImages(iframe.contentDocument, contentFactsIndex) : [];
            this.parts = { engineResult, ownIssues, provided, decorativeImages };
            this.publish(settings, this.parts);
        }
        catch (error) {
            if (error instanceof PreviewErrorResponse) {
                showError(this.container, lll('module.error.previewStatus').replace('{0}', String(error.status)));
            }
            else {
                showError(this.container, lll('module.error.scanFailed'), error instanceof Error ? error.message : '');
            }
            // Lists in the details cannot tell a failed scan from a slow one, so they are told.
            dispatch('scan-failed', scopeOf(settings));
        }
        finally {
            iframe.remove();
        }
    }
    /**
     * Fetches the issues of one provider again and refreshes summary and lists with them. The scan of the
     * rendered page is not repeated, it needs the page module to be loaded again. Ends with `scan-finished`, or
     * with `scan-failed` when there is no scan to refresh.
     */
    async recheck(identifier) {
        const settings = this.settings();
        if (settings === null) {
            return;
        }
        const url = settings.issueProviders[identifier];
        if (url === undefined || this.parts === null) {
            dispatch('scan-failed', scopeOf(settings));
            return;
        }
        const fetched = await new IssueProviderClient().fetchAll({ [identifier]: url });
        this.parts = { ...this.parts, provided: replaceProviderIssues(this.parts.provided, identifier, fetched) };
        this.publish(settings, this.parts);
    }
    publish(settings, parts) {
        const result = {
            ...mergeScanSources(parts.engineResult, parts.ownIssues, parts.provided, settings.replacedRules),
            decorativeImages: parts.decorativeImages,
        };
        const classifier = new ViolationClassifier(settings.classificationRules);
        this.shown = {
            ...result,
            violations: filterForAccess(result.violations.filter((issue) => issue.note !== true), classifier, settings.hasDeveloperCornerAccess),
            incomplete: filterForAccess(result.incomplete, classifier, settings.hasDeveloperCornerAccess),
        };
        renderSummary(this.container, this.shown, settings.moduleUrl, this.reported);
        // Listeners get the complete result; the access filter only shapes this summary. The findings of the editor
        // come classified, so the lists need no classification of their own.
        dispatch('scan-finished', {
            ...scopeOf(settings),
            result,
            editorFindings: editorFindings(result.violations, classifier),
        });
    }
}
// Per element, so the state of a summary ends with its element.
const summaries = new WeakMap();
function summaryOf(container) {
    const summary = summaries.get(container) ?? new PageSummary(container);
    summaries.set(container, summary);
    return summary;
}
/**
 * The summary of a page and, in the language comparison view, of a language column. Without a language it is
 * the one summary above the page.
 */
function findSummary(pageUid, language = null) {
    for (const container of summaryElements()) {
        const settings = readSettings(container);
        if (settings !== null && isInScope(settings, pageUid, language)) {
            return summaryOf(container);
        }
    }
    return null;
}
/**
 * Fetches the issues of one provider again for the summary of the page, in the language comparison view for the
 * summary of the given language column. Answers with `scan-failed` when there is no such summary.
 */
async function recheckProvider(identifier, pageUid, language = null) {
    const summary = findSummary(pageUid, language);
    if (summary === null) {
        dispatch('scan-failed', language === null ? { pageUid } : { pageUid, language });
        return;
    }
    await summary.recheck(identifier);
}
/**
 * Moves the summaries of the language comparison view into their columns. One that finds no column stays above
 * the page.
 */
function placeColumnSummaries() {
    for (const container of summaryElements()) {
        const language = readLanguage(container.dataset['language']);
        if (language !== null) {
            placeInColumn(container, language);
        }
    }
}
/**
 * Scans every summary of the page module. The scans of several language columns run one after the other: each
 * renders the page in a hidden frame and runs the engine in it, which several at once would only slow down.
 */
async function runAutoScan() {
    const scannable = summaryElements()
        .map((container) => summaryOf(container))
        .filter((summary) => summary.canScan());
    // All of them say that they are waiting, also the ones whose scan starts later.
    scannable.forEach((summary) => summary.showLoading());
    for (const summary of scannable) {
        await summary.scan();
    }
}
/**
 * Lets the lists in the details report what they show, see {@link ReportedCounts}. A list in a language column
 * names the language of its summary in the event.
 *
 * @param pageUid only reports for this page; without it the reports for every summary of the document
 */
function listenForReportedCounts(pageUid = null) {
    document.addEventListener('a11y-by-default:summary-counts', (event) => {
        const detail = event
            .detail;
        if (detail === undefined || detail === null || (pageUid !== null && Number(detail.pageUid) !== pageUid)) {
            return;
        }
        const report = readReportedCounts(detail);
        if (report === null) {
            return;
        }
        findSummary(detail.pageUid, detail.language)?.report(String(detail.source ?? ''), report);
    });
}
function listenForRechecks() {
    document.addEventListener('a11y-by-default:recheck-provider', (event) => {
        const detail = event.detail;
        if (detail === undefined || detail === null || typeof detail.identifier !== 'string') {
            return;
        }
        const language = detail.language === undefined || detail.language === null ? null : Number(detail.language);
        void recheckProvider(detail.identifier, Number(detail.pageUid), language);
    });
}
function initialize() {
    listenForRechecks();
    listenForReportedCounts();
    placeColumnSummaries();
    summaryElements().forEach((container) => bindDetailsToggle(container));
    void runAutoScan();
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initialize);
}
else {
    initialize();
}

export { PageSummary, ReportedCountsCollector, bindDetailsToggle, countByImpact, editorFindings, filterForAccess, findSummary, listenForReportedCounts, placeColumnSummaries, readReportedCounts, readSettings, recheckProvider, renderSummary, runAutoScan, sumReportedCounts, summaryElements, writeSummary };
//# sourceMappingURL=page-layout-summary.js.map
