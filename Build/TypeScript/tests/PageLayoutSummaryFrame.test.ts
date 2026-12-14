jest.mock('../src/engines/AxeEngine');

import { AxeEngine } from '../src/engines/AxeEngine';
import {
  bindDetailsToggle,
  listenForReportedCounts,
  readReportedCounts,
  recheckProvider,
  renderSummary,
  ReportedCountsCollector,
  runAutoScan,
  sumReportedCounts,
  writeSummary,
} from '../src/PageLayoutSummary';
import type { AccessibilityIssue, ScanResult } from '../src/types';

const MockAxeEngine = jest.mocked(AxeEngine);

const EMPTY_RESULT: ScanResult = { violations: [], incomplete: [], passes: [], url: '', failedProviders: [] };

function makeIssue(impact: string): AccessibilityIssue {
  return {
    id: 'test-rule',
    impact,
    help: 'Fix this issue',
    helpUrl: 'https://example.com/rule',
    description: 'This is a test violation',
    tags: [],
    nodes: [{ html: '<img src="test.jpg">', target: ['img'], contentElementUid: 1, dataAvailable: false }],
  };
}

function mockTYPO3Lang(): void {
  (window as unknown as Record<string, unknown>).TYPO3 = {
    lang: {
      'module.loading': 'Loading…',
      'module.scanPreviewTitle': 'Accessibility scan preview',
      'module.results.empty': 'No accessibility issues found.',
      'module.results.incomplete': 'Needs review',
      'module.results.providerFailed': 'Additional checks could not be loaded: %s',
      'module.error.scanFailed': 'The scan could not be completed.',
      'module.filters.severity.critical': 'Critical',
      'module.filters.severity.serious': 'Serious',
      'module.filters.severity.moderate': 'Moderate',
      'module.filters.severity.minor': 'Minor',
      'pageHint.label': 'Check Accessibility',
    },
  };
}

/**
 * Same structure as Resources/Private/Templates/PageLayout/Summary.html with one
 * injected partial.
 */
function setupFrame(pageUid = '42'): HTMLElement {
  const container = document.createElement('div');
  container.id = 'a11y-page-summary-app';
  container.dataset['pageUid'] = pageUid;
  container.dataset['previewUri'] = '/preview/' + pageUid;
  container.dataset['axeJsUrl'] = '/axe.min.js';
  container.dataset['moduleUrl'] = '/typo3/module?id=' + pageUid;
  container.dataset['contentFacts'] = '{}';
  container.dataset['classificationRules'] = JSON.stringify({
    'test-rule': { responsibility: 'editor', hint: 'Hint' },
  });
  container.dataset['hasDeveloperCornerAccess'] = '1';
  container.innerHTML = `<div class="callout callout-info d-block" data-a11y-summary>
      <div class="d-flex">
        <div data-a11y-summary-status></div>
        <button type="button" aria-expanded="false" aria-controls="details" data-a11y-summary-toggle
                data-label-show="Show findings" data-label-hide="Hide findings">
          <typo3-backend-icon identifier="actions-chevron-down"></typo3-backend-icon>
          <span data-a11y-summary-toggle-label>Show findings</span>
        </button>
      </div>
      <div id="details" data-a11y-summary-details hidden><ul data-injected-list><li>Injected</li></ul></div>
    </div>`;
  document.body.appendChild(container);
  return container;
}

afterEach(() => {
  document.getElementById('a11y-page-summary-app')?.remove();
});

describe('writeSummary', () => {
  it('fills only the status area of the frame and keeps the injected details', () => {
    const container = setupFrame();

    writeSummary(container, '<div class="callout callout-warning"><div class="callout-body d-flex">Badges</div></div>');

    const frame = container.querySelector('[data-a11y-summary]');
    expect(frame?.classList.contains('callout-warning')).toBe(true);
    expect(frame?.classList.contains('callout-info')).toBe(false);
    expect(container.querySelector('[data-a11y-summary-status]')?.textContent).toBe('Badges');
    expect(container.querySelector('[data-a11y-summary-status] .d-flex')).not.toBeNull();
    expect(container.querySelector('[data-injected-list]')).not.toBeNull();
  });

  it('puts markup without a callout, like the progress bar, into the status area as is', () => {
    const container = setupFrame();

    writeSummary(container, '<typo3-backend-progress-bar label="Loading"></typo3-backend-progress-bar>');

    expect(container.querySelector('[data-a11y-summary-status] typo3-backend-progress-bar')).not.toBeNull();
    expect(container.querySelector('[data-injected-list]')).not.toBeNull();
  });

  it('keeps every callout of the summary, e.g. the failed provider notice', () => {
    const container = setupFrame();

    writeSummary(
      container,
      '<div class="callout callout-warning"><div class="callout-body">Badges</div></div>' +
        '<div class="callout callout-info"><div class="callout-body">Provider failed</div></div>',
    );

    expect(container.querySelector('[data-a11y-summary]')?.classList.contains('callout-warning')).toBe(true);
    expect(container.querySelector('[data-a11y-summary-status]')?.textContent).toBe('BadgesProvider failed');
  });

  it('replaces the whole container without the frame', () => {
    const container = document.createElement('div');
    container.innerHTML = '<p>old</p>';

    writeSummary(container, '<div class="callout callout-success">new</div>');

    expect(container.innerHTML).toBe('<div class="callout callout-success">new</div>');
  });
});

describe('bindDetailsToggle', () => {
  it('opens and closes the details and keeps label, icon and ARIA state in step', () => {
    const container = setupFrame();
    bindDetailsToggle(container);
    const toggle = container.querySelector<HTMLElement>('[data-a11y-summary-toggle]')!;
    const details = container.querySelector<HTMLElement>('[data-a11y-summary-details]')!;

    toggle.click();

    expect(toggle.getAttribute('aria-expanded')).toBe('true');
    expect(details.hidden).toBe(false);
    expect(toggle.querySelector('[data-a11y-summary-toggle-label]')?.textContent).toBe('Hide findings');
    expect(toggle.querySelector('typo3-backend-icon')?.getAttribute('identifier')).toBe('actions-chevron-up');

    toggle.click();

    expect(toggle.getAttribute('aria-expanded')).toBe('false');
    expect(details.hidden).toBe(true);
    expect(toggle.querySelector('[data-a11y-summary-toggle-label]')?.textContent).toBe('Show findings');
  });

  it('does nothing without injected details', () => {
    const container = document.createElement('div');

    expect(() => bindDetailsToggle(container)).not.toThrow();
  });
});

describe('reported counts', () => {
  it('sums the reports of several lists', () => {
    expect(
      sumReportedCounts([
        { counts: { serious: 1, moderate: 2 }, needsReview: 1 },
        { counts: { moderate: 3, minor: 1 }, needsReview: 0 },
      ]),
    ).toEqual({ counts: { serious: 1, moderate: 5, minor: 1 }, needsReview: 1 });
  });

  it('replaces the numbers of a list that reports again', () => {
    const collector = new ReportedCountsCollector();
    collector.record('a', { counts: { serious: 4 }, needsReview: 2 });
    collector.record('b', { counts: { moderate: 1 }, needsReview: 0 });

    expect(collector.record('a', { counts: { serious: 1 }, needsReview: 0 })).toEqual({
      counts: { serious: 1, moderate: 1 },
      needsReview: 0,
    });
  });

  it('accepts a report with non-negative integers for known impacts', () => {
    expect(readReportedCounts({ counts: { critical: 0, serious: 2 }, needsReview: 1 })).toEqual({
      counts: { critical: 0, serious: 2 },
      needsReview: 1,
    });
  });

  it.each([
    ['a count that is not a number', { counts: { serious: 'three' }, needsReview: 0 }],
    ['a count given as a numeric string', { counts: { serious: '3' }, needsReview: 0 }],
    ['a negative count', { counts: { serious: -1 }, needsReview: 0 }],
    ['a fractional count', { counts: { serious: 1.5 }, needsReview: 0 }],
    ['an unknown impact', { counts: { blocker: 1 }, needsReview: 0 }],
    ['counts that are not an object', { counts: [1, 2], needsReview: 0 }],
    ['missing counts', { needsReview: 0 }],
    ['a negative needsReview', { counts: {}, needsReview: -2 }],
    ['a missing needsReview', { counts: {} }],
  ])('rejects %s', (_case, detail) => {
    expect(readReportedCounts(detail)).toBeNull();
  });

  it('renders the reported numbers instead of counting the scan result', () => {
    mockTYPO3Lang();
    const container = setupFrame();
    const result = { ...EMPTY_RESULT, violations: [makeIssue('serious'), makeIssue('serious')] };

    renderSummary(container, result, '/module', { counts: { moderate: 1 }, needsReview: 1 });

    const status = container.querySelector('[data-a11y-summary-status]')?.textContent ?? '';
    expect(status).toContain('1× Moderate');
    expect(status).toContain('1× Needs review');
    expect(status).not.toContain('Serious');
  });

  it('shows the all-clear when the lists report nothing', () => {
    mockTYPO3Lang();
    const container = setupFrame();

    renderSummary(container, { ...EMPTY_RESULT, violations: [makeIssue('serious')] }, '/module', {
      counts: {},
      needsReview: 0,
    });

    expect(container.querySelector('[data-a11y-summary]')?.classList.contains('callout-success')).toBe(true);
  });
});

describe('summary with an injected list', () => {
  beforeEach(() => {
    mockTYPO3Lang();
    const origAppend = Node.prototype.appendChild;
    jest.spyOn(document.body, 'appendChild').mockImplementation(function (this: Node, node: Node): Node {
      const appended = origAppend.call(this, node);
      if (node instanceof HTMLIFrameElement) {
        queueMicrotask(() => node.dispatchEvent(new Event('load')));
      }
      return appended;
    });
    MockAxeEngine.mockImplementation(
      () =>
        ({
          run: jest
            .fn()
            .mockResolvedValue({ ...EMPTY_RESULT, violations: [makeIssue('serious'), makeIssue('serious')] }),
        }) as unknown as AxeEngine,
    );
  });

  afterEach(() => {
    jest.restoreAllMocks();
    document.querySelectorAll('iframe').forEach((frame) => frame.remove());
  });

  it('counts the scan until a list reports, then what the list shows', async () => {
    const container = setupFrame('77');
    listenForReportedCounts(77);

    await runAutoScan();

    expect(container.querySelector('[data-a11y-summary-status]')?.textContent).toContain('2× Serious');

    document.dispatchEvent(
      new CustomEvent('a11y-by-default:summary-counts', {
        detail: { pageUid: 77, source: 'list', counts: { moderate: 1 }, needsReview: 0 },
      }),
    );

    const status = container.querySelector('[data-a11y-summary-status]')?.textContent ?? '';
    expect(status).toContain('1× Moderate');
    expect(status).not.toContain('Serious');
    expect(container.querySelector('[data-injected-list]')).not.toBeNull();
  });

  it('ignores an invalid report and keeps the numbers it had', async () => {
    const container = setupFrame('79');
    listenForReportedCounts(79);
    await runAutoScan();

    document.dispatchEvent(
      new CustomEvent('a11y-by-default:summary-counts', {
        detail: { pageUid: 79, source: 'list', counts: { serious: 'three' }, needsReview: 0 },
      }),
    );

    expect(container.querySelector('[data-a11y-summary-status]')?.textContent).toContain('2× Serious');
  });

  it('ignores reports for another page', async () => {
    const container = setupFrame('78');
    listenForReportedCounts(78);
    await runAutoScan();

    document.dispatchEvent(
      new CustomEvent('a11y-by-default:summary-counts', {
        detail: { pageUid: 1, source: 'list', counts: { moderate: 1 }, needsReview: 0 },
      }),
    );

    expect(container.querySelector('[data-a11y-summary-status]')?.textContent).toContain('2× Serious');
  });
});

describe('recheckProvider', () => {
  const imageIssue = (id: string): AccessibilityIssue => ({ ...makeIssue('serious'), id });

  beforeEach(() => {
    mockTYPO3Lang();
    const origAppend = Node.prototype.appendChild;
    jest.spyOn(document.body, 'appendChild').mockImplementation(function (this: Node, node: Node): Node {
      const appended = origAppend.call(this, node);
      if (node instanceof HTMLIFrameElement) {
        queueMicrotask(() => node.dispatchEvent(new Event('load')));
      }
      return appended;
    });
    MockAxeEngine.mockImplementation(
      () =>
        ({
          run: jest.fn().mockResolvedValue({ ...EMPTY_RESULT, violations: [makeIssue('minor')] }),
        }) as unknown as AxeEngine,
    );
  });

  afterEach(() => {
    jest.restoreAllMocks();
    document.querySelectorAll('iframe').forEach((frame) => frame.remove());
    delete (window as unknown as Record<string, unknown>)['fetch'];
  });

  function provide(issues: AccessibilityIssue[] | null): void {
    (window as unknown as Record<string, unknown>)['fetch'] = jest
      .fn()
      .mockResolvedValue(issues === null ? { ok: false } : { ok: true, json: () => Promise.resolve(issues) });
  }

  it('fetches the provider again, refreshes the summary and reports the new result without a new scan', async () => {
    const container = setupFrame('91');
    container.dataset['issueProviders'] = JSON.stringify({ 'image-check': '/ajax/issues?id=91' });
    provide([imageIssue('image-check/missing-alt-text')]);
    await runAutoScan();
    const finished = jest.fn();
    document.addEventListener('a11y-by-default:scan-finished', finished);
    provide([imageIssue('image-check/a'), imageIssue('image-check/b')]);

    await recheckProvider('image-check', 91);
    document.removeEventListener('a11y-by-default:scan-finished', finished);

    const result = (finished.mock.calls[0]?.[0] as CustomEvent).detail.result as ScanResult;
    expect(result.violations.map((issue) => issue.id)).toEqual(['test-rule', 'image-check/a', 'image-check/b']);
    expect(container.querySelector('[data-a11y-summary-status]')?.textContent).toContain('2× Serious');
    expect(MockAxeEngine).toHaveBeenCalledTimes(1);
  });

  it('reports a provider that fails now, without the findings of before', async () => {
    const container = setupFrame('92');
    container.dataset['issueProviders'] = JSON.stringify({ 'image-check': '/ajax/issues?id=92' });
    provide([imageIssue('image-check/missing-alt-text')]);
    await runAutoScan();
    const finished = jest.fn();
    document.addEventListener('a11y-by-default:scan-finished', finished);
    provide(null);

    await recheckProvider('image-check', 92);
    document.removeEventListener('a11y-by-default:scan-finished', finished);

    const result = (finished.mock.calls[0]?.[0] as CustomEvent).detail.result as ScanResult;
    expect(result.failedProviders).toEqual(['image-check']);
    expect(result.violations.map((issue) => issue.id)).toEqual(['test-rule']);
  });

  it('answers with scan-failed for an unknown provider', async () => {
    setupFrame('93');
    const failed = jest.fn();
    document.addEventListener('a11y-by-default:scan-failed', failed);

    await recheckProvider('nothing', 93);
    document.removeEventListener('a11y-by-default:scan-failed', failed);

    expect(failed).toHaveBeenCalledTimes(1);
  });
});
