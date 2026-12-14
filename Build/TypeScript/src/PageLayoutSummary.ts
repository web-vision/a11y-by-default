import { Typo3Backend } from './backend/Typo3Backend';
import { collectDecorativeImages } from './checks/DecorativeImageRules';
import { ImageRulesCheck } from './checks/ImageRulesCheck';
import { buildContentFactsIndex } from './ContentFacts';
import { AxeEngine } from './engines/AxeEngine';
import { IssueProviderClient } from './scan/IssueProviderClient';
import type { ProviderFetchResult } from './scan/IssueProviderClient';
import { mergeScanSources } from './scan/mergeScanSources';
import { removeCorePreviewNotice } from './scan/removeCorePreviewNotice';
import { replaceProviderIssues } from './scan/replaceProviderIssues';
import { SEVERITY_LEVELS, severityBadgeClass } from './Severity';
import { ViolationClassifier } from './ViolationClassifier';
import type {
  AccessibilityIssue,
  ClassificationRule,
  ContentFacts,
  DecorativeImage,
  EngineResult,
  ScanResult,
} from './types';

interface SummarySettings {
  pageUid: number;
  previewUri: string;
  axeJsUrl: string;
  moduleUrl: string;
  contentFacts: ContentFacts;
  classificationRules: Record<string, ClassificationRule>;
  hasDeveloperCornerAccess: boolean;
  issueProviders: Record<string, string>;
  replacedRules: Record<string, string>;
}

export function readSettings(): SummarySettings | null {
  const appEl = document.getElementById('a11y-page-summary-app');
  if (appEl === null) {
    return null;
  }

  return {
    pageUid: parseInt(appEl.dataset['pageUid'] ?? '0', 10),
    previewUri: appEl.dataset['previewUri'] ?? '',
    axeJsUrl: appEl.dataset['axeJsUrl'] ?? '',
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
 * What the last scan found, kept by source so that one provider can be fetched again without a new scan of the
 * rendered page.
 */
let lastParts: ScanParts | null = null;

function publishResult(settings: SummarySettings, container: HTMLElement, parts: ScanParts): void {
  const result: ScanResult = {
    ...mergeScanSources(parts.engineResult, parts.ownIssues, parts.provided, settings.replacedRules),
    decorativeImages: parts.decorativeImages,
  };
  const classifier = new ViolationClassifier(settings.classificationRules);
  const visibleResult: ScanResult = {
    ...result,
    violations: filterForAccess(
      result.violations.filter((issue) => issue.note !== true),
      classifier,
      settings.hasDeveloperCornerAccess,
    ),
    incomplete: filterForAccess(result.incomplete, classifier, settings.hasDeveloperCornerAccess),
  };
  lastSummary = { container, result: visibleResult, moduleUrl: settings.moduleUrl, pageUid: settings.pageUid };
  renderSummary(container, visibleResult, settings.moduleUrl, reportedCountsByPage.get(settings.pageUid) ?? null);
  // Listeners get the complete result; the access filter only shapes this summary.
  document.dispatchEvent(
    new CustomEvent('a11y-by-default:scan-finished', { detail: { pageUid: settings.pageUid, result } }),
  );
}

/**
 * Fetches the issues of one provider again and refreshes summary and lists with them. The scan of the rendered
 * page is not repeated, it needs the page module to be loaded again. Ends with `scan-finished`, or with
 * `scan-failed` when there is no scan to refresh.
 */
export async function recheckProvider(identifier: string, pageUid: number): Promise<void> {
  const settings = readSettings();
  const container = document.getElementById('a11y-page-summary-app');
  const url = settings?.issueProviders[identifier];
  if (
    settings === null ||
    container === null ||
    settings.pageUid !== pageUid ||
    url === undefined ||
    lastParts === null
  ) {
    document.dispatchEvent(new CustomEvent('a11y-by-default:scan-failed', { detail: { pageUid } }));
    return;
  }

  const fetched = await new IssueProviderClient().fetchAll({ [identifier]: url });
  lastParts = { ...lastParts, provided: replaceProviderIssues(lastParts.provided, identifier, fetched) };
  publishResult(settings, container, lastParts);
}

export async function runAutoScan(): Promise<void> {
  const settings = readSettings();
  if (settings === null || settings.pageUid === 0 || settings.previewUri === '') {
    return;
  }

  const container = document.getElementById('a11y-page-summary-app');
  if (container === null) {
    return;
  }

  showLoading(container);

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

    if (iframe.contentDocument !== null) {
      removeCorePreviewNotice(iframe.contentDocument);
    }
    const contentFactsIndex = buildContentFactsIndex(settings.contentFacts);
    const engine = new AxeEngine(iframe, settings.axeJsUrl, contentFactsIndex);
    const engineResult = await engine.run();
    const ownIssues =
      iframe.contentDocument !== null ? new ImageRulesCheck(lll).run(iframe.contentDocument, contentFactsIndex) : [];
    const provided = await providerFetch;
    // The summary always scans with axe, which carries the decorative rules itself (AxeEngine).
    const decorativeImages =
      iframe.contentDocument !== null ? collectDecorativeImages(iframe.contentDocument, contentFactsIndex) : [];
    const parts: ScanParts = { engineResult, ownIssues, provided, decorativeImages };
    lastParts = parts;
    publishResult(settings, container, parts);
  } catch (error) {
    showError(container, lll('module.error.scanFailed'), error instanceof Error ? error.message : '');
    // Lists in the details cannot tell a failed scan from a slow one, so they are told.
    document.dispatchEvent(new CustomEvent('a11y-by-default:scan-failed', { detail: { pageUid: settings.pageUid } }));
  } finally {
    iframe.remove();
  }
}

let lastSummary: { container: HTMLElement; result: ScanResult; moduleUrl: string; pageUid: number } | null = null;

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

// Per page, so a report never leaks into the summary of another page.
const collectorsByPage = new Map<number, ReportedCountsCollector>();
const reportedCountsByPage = new Map<number, ReportedCounts>();

/**
 * Until the first list reports, the header shows its own count of the scan result.
 */
export function listenForReportedCounts(pageUid: number): void {
  document.addEventListener('a11y-by-default:summary-counts', (event) => {
    const detail = (event as CustomEvent<{ pageUid?: number; source?: string } | null | undefined>).detail;
    if (detail === undefined || detail === null || Number(detail.pageUid) !== pageUid) {
      return;
    }
    const report = readReportedCounts(detail);
    if (report === null) {
      return;
    }
    const collector = collectorsByPage.get(pageUid) ?? new ReportedCountsCollector();
    collectorsByPage.set(pageUid, collector);
    const reported = collector.record(String(detail.source ?? ''), report);
    reportedCountsByPage.set(pageUid, reported);
    if (lastSummary !== null && lastSummary.pageUid === pageUid) {
      renderSummary(lastSummary.container, lastSummary.result, lastSummary.moduleUrl, reported);
    }
  });
}

function listenForRechecks(): void {
  document.addEventListener('a11y-by-default:recheck-provider', (event) => {
    const detail = (event as CustomEvent<{ pageUid?: number; identifier?: string } | null | undefined>).detail;
    if (detail === undefined || detail === null || typeof detail.identifier !== 'string') {
      return;
    }
    void recheckProvider(detail.identifier, Number(detail.pageUid));
  });
}

function initialize(): void {
  listenForRechecks();
  const container = document.getElementById('a11y-page-summary-app');
  if (container !== null) {
    bindDetailsToggle(container);
    listenForReportedCounts(parseInt(container.dataset['pageUid'] ?? '0', 10));
  }
  void runAutoScan();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initialize);
} else {
  initialize();
}
