import { Typo3Backend } from './backend/Typo3Backend';
import { collectDecorativeImages } from './checks/DecorativeImageRules';
import { ImageRulesCheck } from './checks/ImageRulesCheck';
import { buildContentFactsIndex } from './ContentFacts';
import { AxeEngine } from './engines/AxeEngine';
import { placeInColumn } from './PageLayoutColumns';
import { IssueProviderClient } from './scan/IssueProviderClient';
import type { ProviderFetchResult } from './scan/IssueProviderClient';
import { mergeScanSources } from './scan/mergeScanSources';
import { removeCorePreviewNotice } from './scan/removeCorePreviewNotice';
import { assertPreviewAnswered, PreviewErrorResponse } from './scan/PreviewResponse';
import { replaceProviderIssues } from './scan/replaceProviderIssues';
import { SEVERITY_LEVELS, severityBadgeClass } from './Severity';
import { ViolationClassifier } from './ViolationClassifier';
import type {
  AccessibilityIssue,
  ClassificationRule,
  ContentFacts,
  DecorativeImage,
  EditorFinding,
  EngineResult,
  ScanResult,
} from './types';

interface SummarySettings {
  pageUid: number;
  previewUri: string;
  axeJsUrl: string;
  /** The axe-core locale of the language of the user; empty for the English texts built into axe-core. */
  axeLocaleUrl: string;
  moduleUrl: string;
  contentFacts: ContentFacts;
  classificationRules: Record<string, ClassificationRule>;
  hasDeveloperCornerAccess: boolean;
  issueProviders: Record<string, string>;
  replacedRules: Record<string, string>;
  /** The language of the column the summary belongs to; null for the one summary above the page. */
  language: number | null;
  languageTitle: string;
}

const SUMMARY = '#a11y-page-summary-app, [data-a11y-page-summary]';

/**
 * Every summary of the page module: the one above the page, or one per language column of the language
 * comparison view.
 */
export function summaryElements(): HTMLElement[] {
  return [...document.querySelectorAll<HTMLElement>(SUMMARY)];
}

function readLanguage(value: string | undefined): number | null {
  return value !== undefined && /^\d+$/.test(value) ? parseInt(value, 10) : null;
}

/**
 * @param appEl the summary to read; without it the first summary of the page
 */
export function readSettings(appEl: HTMLElement | null = summaryElements()[0] ?? null): SummarySettings | null {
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
    contentFacts: JSON.parse(appEl.dataset['contentFacts'] ?? '{}') as ContentFacts,
    classificationRules: JSON.parse(appEl.dataset['classificationRules'] ?? '{}') as Record<string, ClassificationRule>,
    hasDeveloperCornerAccess: appEl.dataset['hasDeveloperCornerAccess'] === '1',
    issueProviders: JSON.parse(appEl.dataset['issueProviders'] ?? '{}') as Record<string, string>,
    replacedRules: JSON.parse(appEl.dataset['replacedRules'] ?? '{}') as Record<string, string>,
  };
}

// Editors without developer corner access must only see issues they can actually
// act on in this summary — developer-only (and unclassified) findings are hidden,
// mirroring the view-tab filtering in the full module (see FilterController).
export function filterForAccess(
  issues: AccessibilityIssue[],
  classifier: ViolationClassifier,
  hasDeveloperCornerAccess: boolean,
): AccessibilityIssue[] {
  if (hasDeveloperCornerAccess) {
    return issues;
  }

  return issues.filter((issue) => classifier.classify(issue).responsibility === 'editor');
}

/**
 * The findings the editor has to fix, whatever the access of the user: the lists in the details show them to
 * everyone. Notes of issue providers are no findings.
 */
export function editorFindings(issues: AccessibilityIssue[], classifier: ViolationClassifier): EditorFinding[] {
  return issues.flatMap((issue) => {
    if (issue.note === true) {
      return [];
    }
    const classification = classifier.classify(issue);
    return classification.responsibility === 'editor' ? [{ issue, classification }] : [];
  });
}

const lll = (key: string): string => Typo3Backend.getLabel(key);

const CALLOUT_VARIANTS = ['callout-info', 'callout-success', 'callout-warning', 'callout-danger', 'callout-notice'];

/**
 * In the summary frame (PageLayout/Summary.html) the scan only fills the status area
 * and colours the frame, so partials other extensions injected into the details stay.
 * Without the frame the container is replaced as a whole.
 */
export function writeSummary(container: HTMLElement, html: string): void {
  const frame = container.querySelector<HTMLElement>('[data-a11y-summary]');
  const status = container.querySelector<HTMLElement>('[data-a11y-summary-status]');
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

function writeStatus(frame: HTMLElement, status: HTMLElement, html: string): void {
  const template = document.createElement('template');
  template.innerHTML = html;
  const callouts = [...template.content.querySelectorAll<HTMLElement>('.callout')];
  if (callouts.length === 0) {
    status.innerHTML = html;
    return;
  }

  const variant = [...callouts[0]!.classList].find((name) => CALLOUT_VARIANTS.includes(name)) ?? 'callout-info';
  frame.classList.remove(...CALLOUT_VARIANTS);
  frame.classList.add(variant);
  status.replaceChildren(
    ...callouts.map((callout) => {
      const body = callout.querySelector<HTMLElement>('.callout-body') ?? callout;
      const part = document.createElement('div');
      part.className = body.className.replace('callout-body', '').trim();
      part.innerHTML = body.innerHTML;
      return part;
    }),
  );
}

/**
 * The toggle only exists when an extension injected a partial into the details.
 */
export function bindDetailsToggle(container: HTMLElement): void {
  const toggle = container.querySelector<HTMLElement>('[data-a11y-summary-toggle]');
  const details = container.querySelector<HTMLElement>('[data-a11y-summary-details]');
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

/**
 * What an injected list shows, reported through the a11y-by-default:summary-counts
 * browser event. The header counts these numbers instead of the raw scan result, so
 * it never promises findings the list does not show.
 */
export interface ReportedCounts {
  counts: Record<string, number>;
  needsReview: number;
}

const IMPACTS: readonly string[] = SEVERITY_LEVELS;

function isCount(value: unknown): value is number {
  return Number.isInteger(value) && (value as number) >= 0;
}

/**
 * The event comes from another extension, so a report is used only when every number
 * is a non-negative integer and every impact is known; otherwise it is ignored.
 */
export function readReportedCounts(detail: unknown): ReportedCounts | null {
  if (typeof detail !== 'object' || detail === null) {
    return null;
  }
  const { counts, needsReview } = detail as Record<string, unknown>;
  if (typeof counts !== 'object' || counts === null || Array.isArray(counts) || !isCount(needsReview)) {
    return null;
  }
  const entries = Object.entries(counts);
  if (!entries.every(([impact, count]) => IMPACTS.includes(impact) && isCount(count))) {
    return null;
  }
  return { counts: Object.fromEntries(entries) as Record<string, number>, needsReview };
}

/**
 * Several injected lists show different findings, so the header shows their sum.
 */
export function sumReportedCounts(reports: Iterable<ReportedCounts>): ReportedCounts {
  const sum: ReportedCounts = { counts: {}, needsReview: 0 };
  for (const report of reports) {
    for (const [impact, count] of Object.entries(report.counts)) {
      sum.counts[impact] = (sum.counts[impact] ?? 0) + count;
    }
    sum.needsReview += report.needsReview;
  }
  return sum;
}

function escapeHtml(str: string): string {
  return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function showLoading(container: HTMLElement): void {
  writeSummary(
    container,
    `<typo3-backend-progress-bar
        label="${escapeHtml(lll('module.loading'))}">
    </typo3-backend-progress-bar>`,
  );
}

function showError(container: HTMLElement, message: string, detail = ''): void {
  const detailHtml = detail !== '' ? `<p class="small mb-0" lang="en">${escapeHtml(detail)}</p>` : '';
  writeSummary(
    container,
    `<div class="callout callout-danger">
        <div class="callout-body"><p>${escapeHtml(message)}</p>${detailHtml}</div>
    </div>`,
  );
}

export function countByImpact(issues: ScanResult['violations']): Record<string, number> {
  const counts: Record<string, number> = Object.fromEntries(IMPACTS.map((impact) => [impact, 0]));
  for (const issue of issues) {
    if (issue.impact in counts) {
      counts[issue.impact]++;
    }
  }
  return counts;
}

export function renderSummary(
  container: HTMLElement,
  result: ScanResult,
  moduleUrl: string,
  reported: ReportedCounts | null = null,
): void {
  const counts = reported !== null ? { ...countByImpact([]), ...reported.counts } : countByImpact(result.violations);
  const totalViolations = Object.values(counts).reduce((sum, count) => sum + count, 0);
  const totalIncomplete = reported !== null ? reported.needsReview : result.incomplete.length;
  const moduleLink = `<a href="${escapeHtml(moduleUrl)}" class="btn btn-sm btn-default"><typo3-backend-icon identifier="ext-a11y_by_default-check-accessibility" size="small"></typo3-backend-icon> ${escapeHtml(lll('pageHint.label'))}</a>`;
  const failedMessage =
    result.failedProviders.length > 0
      ? lll('module.results.providerFailed').replace('%s', () => escapeHtml(result.failedProviders.join(', ')))
      : '';
  const failedNotice =
    failedMessage !== ''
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
    writeSummary(
      container,
      `<div class="callout callout-success">
            <div class="callout-body d-flex align-items-center gap-3 flex-wrap">
                <span>${escapeHtml(lll('module.results.empty'))}</span>
                ${moduleLink}
            </div>
        </div>`,
    );
    return;
  }

  const violationBadges = Object.entries(counts)
    .filter(([, count]) => count > 0)
    .map(
      ([impact, count]) =>
        `<span class="badge ${severityBadgeClass(impact)}">${count}&times; ${escapeHtml(lll(`module.filters.severity.${impact}`))}</span>`,
    )
    .join(' ');

  const incompleteBadge =
    totalIncomplete > 0
      ? ` <span class="badge text-bg-secondary">${totalIncomplete}&times; ${escapeHtml(lll('module.results.incomplete'))}</span>`
      : '';

  writeSummary(
    container,
    `<div class="callout callout-warning">
        <div class="callout-body d-flex align-items-center gap-3 flex-wrap">
            <span class="d-flex gap-1 flex-wrap">${violationBadges}${incompleteBadge}</span>
            ${moduleLink}
        </div>
    </div>${failedNotice}`,
  );
}

interface ScanParts {
  engineResult: EngineResult;
  ownIssues: AccessibilityIssue[];
  provided: ProviderFetchResult;
  decorativeImages: DecorativeImage[];
}

/**
 * Keeps the latest report per list: a list that reports again replaces its own numbers.
 */
export class ReportedCountsCollector {
  private readonly bySource = new Map<string, ReportedCounts>();

  record(source: string, report: ReportedCounts): ReportedCounts {
    this.bySource.set(source, report);
    return sumReportedCounts(this.bySource.values());
  }
}

/**
 * Which summary an event is about. The summary of a language column adds its language; the one summary above
 * the page has none, so its events stay as they were before the columns had summaries of their own.
 */
interface SummaryScope {
  pageUid: number;
  language?: number;
}

function scopeOf(settings: SummarySettings): SummaryScope {
  return settings.language === null
    ? { pageUid: settings.pageUid }
    : { pageUid: settings.pageUid, language: settings.language };
}

function isInScope(settings: SummarySettings, pageUid: unknown, language: unknown): boolean {
  if (Number(pageUid) !== settings.pageUid) {
    return false;
  }
  return language === undefined || language === null
    ? settings.language === null
    : Number(language) === settings.language;
}

function dispatch(
  name: string,
  detail: SummaryScope & { result?: ScanResult; editorFindings?: EditorFinding[] },
): void {
  document.dispatchEvent(new CustomEvent(`a11y-by-default:${name}`, { detail }));
}

/**
 * One summary with the scan behind it. The state is kept per summary, so the columns of the language comparison
 * view neither share a scan result nor the counts their lists report.
 */
export class PageSummary {
  /**
   * What the last scan found, kept by source so that one provider can be fetched again without a new scan of
   * the rendered page.
   */
  private parts: ScanParts | null = null;
  private shown: ScanResult | null = null;
  private reported: ReportedCounts | null = null;
  private readonly collector = new ReportedCountsCollector();

  constructor(private readonly container: HTMLElement) {}

  /** Read on every use: the attributes are the single source, also when a test or an extension changes them. */
  settings(): SummarySettings | null {
    return readSettings(this.container);
  }

  canScan(): boolean {
    const settings = this.settings();
    return settings !== null && settings.pageUid !== 0 && settings.previewUri !== '';
  }

  showLoading(): void {
    showLoading(this.container);
  }

  /**
   * Until the first list reports, the header shows its own count of the scan result.
   */
  report(source: string, report: ReportedCounts): void {
    this.reported = this.collector.record(source, report);
    const settings = this.settings();
    if (this.shown !== null && settings !== null) {
      renderSummary(this.container, this.shown, settings.moduleUrl, this.reported);
    }
  }

  async scan(): Promise<void> {
    const settings = this.settings();
    if (settings === null || !this.canScan()) {
      return;
    }

    const iframe = document.createElement('iframe');
    iframe.src = settings.previewUri;
    iframe.style.cssText = 'position:absolute;width:1px;height:1px;left:-9999px;top:-9999px;';
    iframe.setAttribute('aria-hidden', 'true');
    iframe.setAttribute('tabindex', '-1');
    iframe.title = lll('module.scanPreviewTitle');
    document.body.appendChild(iframe);
    const providerFetch = new IssueProviderClient().fetchAll(settings.issueProviders);

    try {
      await new Promise<void>((resolve, reject) => {
        const timeout = window.setTimeout(() => reject(new Error('Iframe load timeout after 30s')), 30000);
        iframe.addEventListener(
          'load',
          () => {
            window.clearTimeout(timeout);
            resolve();
          },
          { once: true },
        );
        iframe.addEventListener(
          'error',
          () => {
            window.clearTimeout(timeout);
            reject(new Error('Iframe failed to load'));
          },
          { once: true },
        );
      });

      assertPreviewAnswered(iframe);
      if (iframe.contentDocument !== null) {
        removeCorePreviewNotice(iframe.contentDocument);
      }
      const contentFactsIndex = buildContentFactsIndex(settings.contentFacts);
      const engine = new AxeEngine(iframe, settings.axeJsUrl, contentFactsIndex, settings.axeLocaleUrl);
      const engineResult = await engine.run();
      const ownIssues =
        iframe.contentDocument !== null ? new ImageRulesCheck(lll).run(iframe.contentDocument, contentFactsIndex) : [];
      const provided = await providerFetch;
      // The summary always scans with axe, which carries the decorative rules itself (AxeEngine).
      const decorativeImages =
        iframe.contentDocument !== null ? collectDecorativeImages(iframe.contentDocument, contentFactsIndex) : [];
      this.parts = { engineResult, ownIssues, provided, decorativeImages };
      this.publish(settings, this.parts);
    } catch (error) {
      if (error instanceof PreviewErrorResponse) {
        showError(this.container, lll('module.error.previewStatus').replace('{0}', String(error.status)));
      } else {
        showError(this.container, lll('module.error.scanFailed'), error instanceof Error ? error.message : '');
      }
      // Lists in the details cannot tell a failed scan from a slow one, so they are told.
      dispatch('scan-failed', scopeOf(settings));
    } finally {
      iframe.remove();
    }
  }

  /**
   * Fetches the issues of one provider again and refreshes summary and lists with them. The scan of the
   * rendered page is not repeated, it needs the page module to be loaded again. Ends with `scan-finished`, or
   * with `scan-failed` when there is no scan to refresh.
   */
  async recheck(identifier: string): Promise<void> {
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

  private publish(settings: SummarySettings, parts: ScanParts): void {
    const result: ScanResult = {
      ...mergeScanSources(parts.engineResult, parts.ownIssues, parts.provided, settings.replacedRules),
      decorativeImages: parts.decorativeImages,
    };
    const classifier = new ViolationClassifier(settings.classificationRules);
    this.shown = {
      ...result,
      violations: filterForAccess(
        result.violations.filter((issue) => issue.note !== true),
        classifier,
        settings.hasDeveloperCornerAccess,
      ),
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
const summaries = new WeakMap<HTMLElement, PageSummary>();

function summaryOf(container: HTMLElement): PageSummary {
  const summary = summaries.get(container) ?? new PageSummary(container);
  summaries.set(container, summary);
  return summary;
}

/**
 * The summary of a page and, in the language comparison view, of a language column. Without a language it is
 * the one summary above the page.
 */
export function findSummary(pageUid: unknown, language: unknown = null): PageSummary | null {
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
export async function recheckProvider(
  identifier: string,
  pageUid: number,
  language: number | null = null,
): Promise<void> {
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
export function placeColumnSummaries(): void {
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
export async function runAutoScan(): Promise<void> {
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
export function listenForReportedCounts(pageUid: number | null = null): void {
  document.addEventListener('a11y-by-default:summary-counts', (event) => {
    const detail = (event as CustomEvent<{ pageUid?: number; language?: number; source?: string } | null | undefined>)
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

function listenForRechecks(): void {
  document.addEventListener('a11y-by-default:recheck-provider', (event) => {
    const detail = (
      event as CustomEvent<{ pageUid?: number; language?: number; identifier?: string } | null | undefined>
    ).detail;
    if (detail === undefined || detail === null || typeof detail.identifier !== 'string') {
      return;
    }
    const language = detail.language === undefined || detail.language === null ? null : Number(detail.language);
    void recheckProvider(detail.identifier, Number(detail.pageUid), language);
  });
}

function initialize(): void {
  listenForRechecks();
  listenForReportedCounts();
  placeColumnSummaries();
  summaryElements().forEach((container) => bindDetailsToggle(container));
  void runAutoScan();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initialize);
} else {
  initialize();
}
