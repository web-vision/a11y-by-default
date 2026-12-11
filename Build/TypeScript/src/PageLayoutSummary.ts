import { Typo3Backend } from './backend/Typo3Backend';
import { ImageRulesCheck } from './checks/ImageRulesCheck';
import { buildContentFactsIndex } from './ContentFacts';
import { AxeEngine } from './engines/AxeEngine';
import { IssueProviderClient } from './scan/IssueProviderClient';
import { mergeScanSources } from './scan/mergeScanSources';
import { ViolationClassifier } from './ViolationClassifier';
import type { AccessibilityIssue, ClassificationRule, ContentFacts, ScanResult } from './types';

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

function escapeHtml(str: string): string {
  return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function showLoading(container: HTMLElement): void {
  container.innerHTML = `<typo3-backend-progress-bar
        label="${escapeHtml(lll('module.loading'))}">
    </typo3-backend-progress-bar>`;
}

function showError(container: HTMLElement, message: string, detail = ''): void {
  const detailHtml = detail !== '' ? `<p class="small mb-0" lang="en">${escapeHtml(detail)}</p>` : '';
  container.innerHTML = `<div class="callout callout-danger">
        <div class="callout-body"><p>${escapeHtml(message)}</p>${detailHtml}</div>
    </div>`;
}

export function countByImpact(issues: ScanResult['violations']): Record<string, number> {
  const counts: Record<string, number> = { critical: 0, serious: 0, moderate: 0, minor: 0 };
  for (const issue of issues) {
    if (issue.impact in counts) {
      counts[issue.impact]++;
    }
  }
  return counts;
}

export function renderSummary(container: HTMLElement, result: ScanResult, moduleUrl: string): void {
  const totalViolations = result.violations.length;
  const totalIncomplete = result.incomplete.length;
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
    container.innerHTML = failedNotice;
    return;
  }

  if (totalViolations === 0 && totalIncomplete === 0) {
    container.innerHTML = `<div class="callout callout-success">
            <div class="callout-body d-flex align-items-center gap-3 flex-wrap">
                <span>${escapeHtml(lll('module.results.empty'))}</span>
                ${moduleLink}
            </div>
        </div>`;
    return;
  }

  const badgeMap: Record<string, string> = {
    critical: 'text-bg-danger',
    serious: 'text-bg-warning',
    moderate: 'text-bg-info',
    minor: 'text-bg-secondary',
  };
  const counts = countByImpact(result.violations);

  const violationBadges = Object.entries(counts)
    .filter(([, count]) => count > 0)
    .map(
      ([impact, count]) =>
        `<span class="badge ${badgeMap[impact]}">${count}&times; ${escapeHtml(lll(`module.filters.severity.${impact}`))}</span>`,
    )
    .join(' ');

  const incompleteBadge =
    totalIncomplete > 0
      ? ` <span class="badge text-bg-secondary">${totalIncomplete}&times; ${escapeHtml(lll('module.results.incomplete'))}</span>`
      : '';

  container.innerHTML = `<div class="callout callout-warning">
        <div class="callout-body d-flex align-items-center gap-3 flex-wrap">
            <span class="d-flex gap-1 flex-wrap">${violationBadges}${incompleteBadge}</span>
            ${moduleLink}
        </div>
    </div>${failedNotice}`;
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

    const contentFactsIndex = buildContentFactsIndex(settings.contentFacts);
    const engine = new AxeEngine(iframe, settings.axeJsUrl, contentFactsIndex);
    const engineResult = await engine.run();
    const ownIssues =
      iframe.contentDocument !== null ? new ImageRulesCheck(lll).run(iframe.contentDocument, contentFactsIndex) : [];
    const provided = await providerFetch;
    const result = mergeScanSources(engineResult, ownIssues, provided, settings.replacedRules);
    const classifier = new ViolationClassifier(settings.classificationRules);
    const visibleResult: ScanResult = {
      ...result,
      violations: filterForAccess(result.violations, classifier, settings.hasDeveloperCornerAccess),
      incomplete: filterForAccess(result.incomplete, classifier, settings.hasDeveloperCornerAccess),
    };
    renderSummary(container, visibleResult, settings.moduleUrl);
    // Listeners get the complete result; the access filter only shapes this summary.
    document.dispatchEvent(
      new CustomEvent('a11y-by-default:scan-finished', { detail: { pageUid: settings.pageUid, result } }),
    );
  } catch (error) {
    showError(container, lll('module.error.scanFailed'), error instanceof Error ? error.message : '');
  } finally {
    iframe.remove();
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', runAutoScan);
} else {
  runAutoScan();
}
