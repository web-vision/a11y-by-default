jest.mock('../src/engines/AxeEngine');

import { AxeEngine } from '../src/engines/AxeEngine';
import {
  countByImpact,
  editorFindings,
  filterForAccess,
  readSettings,
  renderSummary,
  runAutoScan,
} from '../src/PageLayoutSummary';
import { ViolationClassifier } from '../src/ViolationClassifier';
import type { AccessibilityIssue, ClassificationRule, ScanResult } from '../src/types';

const MockAxeEngine = jest.mocked(AxeEngine);

const EMPTY_RESULT: ScanResult = { violations: [], incomplete: [], passes: [], url: '', failedProviders: [] };

const TEST_CLASSIFICATION_RULES: Record<string, ClassificationRule> = {
  'test-rule': { responsibility: 'editor', hint: 'Editor hint' },
};

function makeIssue(impact: string, id = 'test-rule'): AccessibilityIssue {
  return {
    id,
    impact,
    help: 'Fix this issue',
    helpUrl: 'https://example.com/rule',
    description: 'This is a test violation',
    tags: [],
    // contentElementUid + dataAvailable: false simulate an axe finding correlated to a
    // content element with missing DB data — the case ViolationClassifier treats as editor-fixable.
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
      'module.error.previewStatus': 'The preview answered with status {0}.',
      'module.filters.severity.critical': 'Critical',
      'module.filters.severity.serious': 'Serious',
      'module.filters.severity.moderate': 'Moderate',
      'module.filters.severity.minor': 'Minor',
      'pageHint.label': 'Check Accessibility',
    },
  };
}

function mockIframeLoad(): void {
  const origAppend = Node.prototype.appendChild;
  jest.spyOn(document.body, 'appendChild').mockImplementation(function (this: Node, node: Node): Node {
    const result = origAppend.call(this, node);
    if (node instanceof HTMLIFrameElement) {
      queueMicrotask(() => node.dispatchEvent(new Event('load')));
    }
    return result;
  });
}

function setupAppElement(overrides: Partial<Record<string, string>> = {}): HTMLElement {
  const el = document.createElement('div');
  el.id = 'a11y-page-summary-app';
  el.dataset['pageUid'] = overrides['pageUid'] ?? '42';
  el.dataset['previewUri'] = overrides['previewUri'] ?? '/preview/42';
  el.dataset['axeJsUrl'] = overrides['axeJsUrl'] ?? '/axe.min.js';
  el.dataset['moduleUrl'] = overrides['moduleUrl'] ?? '/typo3/module?id=42';
  el.dataset['contentFacts'] = overrides['contentFacts'] ?? '{}';
  el.dataset['classificationRules'] = overrides['classificationRules'] ?? JSON.stringify(TEST_CLASSIFICATION_RULES);
  el.dataset['hasDeveloperCornerAccess'] = overrides['hasDeveloperCornerAccess'] ?? '0';
  document.body.appendChild(el);
  return el;
}

// --- countByImpact ---

describe('countByImpact', () => {
  it('returns all zeros for an empty array', () => {
    expect(countByImpact([])).toEqual({ critical: 0, serious: 0, moderate: 0, minor: 0 });
  });

  it('counts violations by impact level', () => {
    const issues = [makeIssue('critical'), makeIssue('critical'), makeIssue('serious'), makeIssue('moderate')];
    expect(countByImpact(issues)).toEqual({ critical: 2, serious: 1, moderate: 1, minor: 0 });
  });

  it('ignores issues with unknown impact levels', () => {
    expect(countByImpact([makeIssue('unknown')])).toEqual({
      critical: 0,
      serious: 0,
      moderate: 0,
      minor: 0,
    });
  });

  it('counts all four impact levels independently', () => {
    const issues = ['critical', 'serious', 'moderate', 'minor'].map((impact) => makeIssue(impact));
    expect(countByImpact(issues)).toEqual({ critical: 1, serious: 1, moderate: 1, minor: 1 });
  });
});

// --- readSettings ---

describe('readSettings', () => {
  afterEach(() => {
    document.getElementById('a11y-page-summary-app')?.remove();
  });

  it('returns null when app element is absent', () => {
    expect(readSettings()).toBeNull();
  });

  it('parses all data attributes from the app element', () => {
    setupAppElement();
    expect(readSettings()).toEqual({
      pageUid: 42,
      previewUri: '/preview/42',
      axeJsUrl: '/axe.min.js',
      axeLocaleUrl: '',
      moduleUrl: '/typo3/module?id=42',
      contentFacts: {},
      classificationRules: TEST_CLASSIFICATION_RULES,
      hasDeveloperCornerAccess: false,
      issueProviders: {},
      replacedRules: {},
      // The one summary above the page belongs to no language column.
      language: null,
      languageTitle: '',
    });
  });

  it('parses the axe locale of the language of the user', () => {
    const el = setupAppElement();
    el.dataset['axeLocaleUrl'] = '/axe-locales/de.json';
    expect(readSettings()?.axeLocaleUrl).toBe('/axe-locales/de.json');
  });

  it('parses the issue providers and replaced rules', () => {
    const el = setupAppElement();
    el.dataset['issueProviders'] = '{"shop":"/shop-issues"}';
    el.dataset['replacedRules'] = '{"a11y-img-alt-filename":"shop"}';
    expect(readSettings()?.issueProviders).toEqual({ shop: '/shop-issues' });
    expect(readSettings()?.replacedRules).toEqual({ 'a11y-img-alt-filename': 'shop' });
  });

  it('parses hasDeveloperCornerAccess as a boolean', () => {
    setupAppElement({ hasDeveloperCornerAccess: '1' });
    expect(readSettings()?.hasDeveloperCornerAccess).toBe(true);
  });

  it('parses pageUid as an integer', () => {
    setupAppElement({ pageUid: '7' });
    expect(readSettings()?.pageUid).toBe(7);
  });
});

// --- filterForAccess ---

describe('filterForAccess', () => {
  const rules: Record<string, ClassificationRule> = {
    'editor-rule': { responsibility: 'editor', hint: 'Editor hint' },
    'developer-rule': { responsibility: 'developer', hint: 'Developer hint' },
  };
  const classifier = new ViolationClassifier(rules);

  it('returns only editor-responsibility issues without developer corner access', () => {
    const issues = [makeIssue('critical', 'editor-rule'), makeIssue('serious', 'developer-rule')];
    const filtered = filterForAccess(issues, classifier, false);
    expect(filtered).toEqual([issues[0]]);
  });

  it('hides issues with no matching classification rule without developer corner access', () => {
    const issues = [makeIssue('critical', 'unclassified-rule')];
    expect(filterForAccess(issues, classifier, false)).toEqual([]);
  });

  it('keeps a node-less editor marker without developer corner access', () => {
    const marker: AccessibilityIssue = { ...makeIssue('minor', 'editor-rule'), nodes: [] };
    expect(filterForAccess([marker], classifier, false)).toEqual([marker]);
  });

  it('does not render a green summary when only the node-less marker is left for an editor', () => {
    const marker: AccessibilityIssue = { ...makeIssue('minor', 'editor-rule'), nodes: [] };
    const container = document.createElement('div');
    const result: ScanResult = {
      ...EMPTY_RESULT,
      incomplete: filterForAccess([marker], classifier, false),
    };
    renderSummary(container, result, '/module');
    expect(container.querySelector('.callout-success')).toBeNull();
  });

  it('returns all issues with developer corner access', () => {
    const issues = [makeIssue('critical', 'editor-rule'), makeIssue('serious', 'developer-rule')];
    expect(filterForAccess(issues, classifier, true)).toEqual(issues);
  });
});

// --- renderSummary ---

describe('renderSummary', () => {
  let container: HTMLElement;

  beforeEach(() => {
    mockTYPO3Lang();
    container = document.createElement('div');
    document.body.appendChild(container);
  });

  afterEach(() => {
    container.remove();
  });

  it('renders a success callout when there are no violations or incomplete issues', () => {
    renderSummary(container, EMPTY_RESULT, '/module');
    expect(container.querySelector('.callout-success')).not.toBeNull();
    expect(container.querySelector('.callout-warning')).toBeNull();
  });

  it('includes a link to the module in the success callout', () => {
    renderSummary(container, EMPTY_RESULT, '/module?id=99');
    const link = container.querySelector('a');
    expect(link?.getAttribute('href')).toBe('/module?id=99');
  });

  it('does not report all clear when a provider failed and nothing was found', () => {
    renderSummary(container, { ...EMPTY_RESULT, failedProviders: ['vendor'] }, '/module');
    expect(container.querySelector('.callout-success')).toBeNull();
    expect(container.querySelector('.callout-warning')).toBeNull();
    expect(container.textContent).not.toContain('No accessibility issues found.');
    const notice = container.querySelector('.callout-info');
    expect(notice?.textContent).toContain('Additional checks could not be loaded: vendor');
    expect(container.querySelector('a')?.getAttribute('href')).toBe('/module');
  });

  it('escapes and joins the failed provider identifiers without interpreting replacement patterns', () => {
    renderSummary(container, { ...EMPTY_RESULT, failedProviders: ['<b>x</b>', 'a$&b'] }, '/module');
    expect(container.innerHTML).toContain('&lt;b&gt;x&lt;/b&gt;, a$&amp;b');
    expect(container.querySelector('b')).toBeNull();
  });

  it('shows the findings and the failed provider notice together', () => {
    const result: ScanResult = { ...EMPTY_RESULT, violations: [makeIssue('serious')], failedProviders: ['vendor'] };
    renderSummary(container, result, '/module');
    expect(container.querySelector('.callout-warning')).not.toBeNull();
    expect(container.querySelector('.callout-info')?.textContent).toContain('vendor');
  });

  it('shows no notice when no provider failed', () => {
    renderSummary(container, { ...EMPTY_RESULT, violations: [makeIssue('serious')] }, '/module');
    expect(container.querySelector('.callout-info')).toBeNull();
  });

  it('renders a warning callout when violations are present', () => {
    const result: ScanResult = { ...EMPTY_RESULT, violations: [makeIssue('serious')] };
    renderSummary(container, result, '/module');
    expect(container.querySelector('.callout-warning')).not.toBeNull();
    expect(container.querySelector('.callout-success')).toBeNull();
  });

  it('shows a text-bg-danger badge for critical violations', () => {
    const result: ScanResult = {
      ...EMPTY_RESULT,
      violations: [makeIssue('critical'), makeIssue('critical')],
    };
    renderSummary(container, result, '/module');
    const badge = container.querySelector('.text-bg-danger');
    expect(badge).not.toBeNull();
    expect(badge?.textContent).toContain('2');
  });

  it('shows a orange badge for serious violations', () => {
    const result: ScanResult = { ...EMPTY_RESULT, violations: [makeIssue('serious')] };
    renderSummary(container, result, '/module');
    expect(container.querySelector('.a11y-severity-serious')).not.toBeNull();
  });

  it('shows a yellow badge for moderate violations', () => {
    const result: ScanResult = { ...EMPTY_RESULT, violations: [makeIssue('moderate')] };
    renderSummary(container, result, '/module');
    expect(container.querySelector('.text-bg-warning')).not.toBeNull();
  });

  it('shows a text-bg-secondary badge for minor violations', () => {
    const result: ScanResult = { ...EMPTY_RESULT, violations: [makeIssue('minor')] };
    renderSummary(container, result, '/module');
    expect(container.querySelector('.text-bg-secondary')).not.toBeNull();
  });

  it('does not render a badge for impact levels with zero count', () => {
    const result: ScanResult = { ...EMPTY_RESULT, violations: [makeIssue('critical')] };
    renderSummary(container, result, '/module');
    const badgeTexts = Array.from(container.querySelectorAll('.badge')).map((b) => b.textContent ?? '');
    expect(badgeTexts.some((t) => t.includes('Serious'))).toBe(false);
    expect(badgeTexts.some((t) => t.includes('Moderate'))).toBe(false);
    expect(badgeTexts.some((t) => t.includes('Minor'))).toBe(false);
  });

  it('labels the badges with the translated severity instead of the raw impact value', () => {
    const result: ScanResult = { ...EMPTY_RESULT, violations: [makeIssue('critical'), makeIssue('minor')] };
    renderSummary(container, result, '/module');
    expect(container.querySelector('.text-bg-danger')?.textContent).toBe('1× Critical');
    expect(container.querySelector('.text-bg-secondary')?.textContent).toBe('1× Minor');
  });

  it('shows a badge for incomplete issues even without violations', () => {
    const result: ScanResult = { ...EMPTY_RESULT, incomplete: [makeIssue('moderate')] };
    renderSummary(container, result, '/module');
    expect(container.querySelector('.callout-warning')).not.toBeNull();
    const badges = container.querySelectorAll('.badge');
    const hasIncomplete = Array.from(badges).some((b) => b.textContent?.includes('1'));
    expect(hasIncomplete).toBe(true);
  });

  it('includes a link to the module in the warning callout', () => {
    const result: ScanResult = { ...EMPTY_RESULT, violations: [makeIssue('serious')] };
    renderSummary(container, result, '/module?id=5');
    const link = container.querySelector('a');
    expect(link?.getAttribute('href')).toBe('/module?id=5');
  });
});

// --- runAutoScan ---

describe('runAutoScan', () => {
  beforeEach(() => {
    mockTYPO3Lang();
    mockIframeLoad();
    MockAxeEngine.mockImplementation(
      () => ({ run: jest.fn().mockResolvedValue(EMPTY_RESULT) }) as unknown as AxeEngine,
    );
  });

  afterEach(() => {
    jest.restoreAllMocks();
    document.getElementById('a11y-page-summary-app')?.remove();
    document.querySelectorAll('iframe').forEach((f) => f.remove());
  });

  it('returns without error when app element is absent', async () => {
    await expect(runAutoScan()).resolves.toBeUndefined();
    expect(MockAxeEngine).not.toHaveBeenCalled();
  });

  it('scans with the axe locale, so the rule texts are in the language of the user', async () => {
    const el = setupAppElement();
    el.dataset['axeLocaleUrl'] = '/axe-locales/de.json';

    await runAutoScan();

    expect(MockAxeEngine).toHaveBeenCalledWith(
      expect.anything(),
      '/axe.min.js',
      expect.anything(),
      '/axe-locales/de.json',
    );
  });

  it('scans the page without the preview badge of the core', async () => {
    setupAppElement();
    const badgeSeen: boolean[] = [];
    MockAxeEngine.mockImplementation(
      (iframe: HTMLIFrameElement) =>
        ({
          run: jest.fn(async () => {
            badgeSeen.push(iframe.contentDocument?.getElementById('typo3-preview-info') !== null);
            return EMPTY_RESULT;
          }),
        }) as unknown as AxeEngine,
    );
    jest.mocked(document.body.appendChild).mockImplementation(function (this: Node, node: Node): Node {
      const result = Node.prototype.appendChild.call(this, node);
      if (node instanceof HTMLIFrameElement) {
        Object.defineProperty(node, 'contentDocument', {
          value: new DOMParser().parseFromString(
            '<html><body><main><h1>Page</h1></main><div id="typo3-preview-info">Preview</div></body></html>',
            'text/html',
          ),
        });
        queueMicrotask(() => node.dispatchEvent(new Event('load')));
      }
      return result;
    });

    await runAutoScan();

    expect(badgeSeen).toEqual([false]);
  });

  it('returns without scanning when previewUri is empty', async () => {
    setupAppElement({ previewUri: '' });
    await runAutoScan();
    expect(MockAxeEngine).not.toHaveBeenCalled();
  });

  it('shows loading indicator before the scan completes', () => {
    setupAppElement();
    // AxeEngine.run never resolves — scan stays in progress
    MockAxeEngine.mockImplementation(
      () => ({ run: jest.fn().mockReturnValue(new Promise(() => {})) }) as unknown as AxeEngine,
    );
    // Don't await — check synchronous state up to first await
    runAutoScan();
    const el = document.getElementById('a11y-page-summary-app');
    expect(el?.querySelector('typo3-backend-progress-bar')).not.toBeNull();
  });

  it('renders a success callout when no violations are found', async () => {
    setupAppElement();
    await runAutoScan();
    const el = document.getElementById('a11y-page-summary-app');
    expect(el?.querySelector('.callout-success')).not.toBeNull();
  });

  it('renders a warning callout with badges when violations are found', async () => {
    setupAppElement();
    MockAxeEngine.mockImplementation(
      () =>
        ({
          run: jest.fn().mockResolvedValue({
            ...EMPTY_RESULT,
            violations: [makeIssue('serious'), makeIssue('critical')],
          }),
        }) as unknown as AxeEngine,
    );
    await runAutoScan();
    const el = document.getElementById('a11y-page-summary-app');
    expect(el?.querySelector('.callout-warning')).not.toBeNull();
    expect(el?.querySelector('.text-bg-danger')).not.toBeNull();
    expect(el?.querySelector('.a11y-severity-serious')).not.toBeNull();
  });

  it('reports the status of an error page instead of scanning it', async () => {
    setupAppElement({ hasDeveloperCornerAccess: '1' });
    const origAppend = Node.prototype.appendChild;
    jest.spyOn(document.body, 'appendChild').mockImplementation(function (this: Node, node: Node): Node {
      const result = origAppend.call(this, node);
      if (node instanceof HTMLIFrameElement) {
        Object.defineProperty(node, 'contentDocument', {
          value: new DOMParser().parseFromString('<html><body><h1>Oops</h1></body></html>', 'text/html'),
        });
        Object.defineProperty(node, 'contentWindow', {
          value: { performance: { getEntriesByType: () => [{ responseStatus: 500 }] } },
        });
        queueMicrotask(() => node.dispatchEvent(new Event('load')));
      }
      return result;
    });
    await runAutoScan();
    const el = document.getElementById('a11y-page-summary-app');
    expect(el?.querySelector('.callout-danger')?.textContent).toContain('The preview answered with status 500.');
    expect(AxeEngine).not.toHaveBeenCalled();
  });

  it('includes the own image rule issues found in the preview document', async () => {
    setupAppElement({ hasDeveloperCornerAccess: '1' });
    const origAppend = Node.prototype.appendChild;
    jest.spyOn(document.body, 'appendChild').mockImplementation(function (this: Node, node: Node): Node {
      const result = origAppend.call(this, node);
      if (node instanceof HTMLIFrameElement) {
        Object.defineProperty(node, 'contentDocument', {
          value: new DOMParser().parseFromString(
            '<html><body><img src="a.jpg" alt="Cat" title="Cat"><img src="b.jpg" alt="IMG_1234"></body></html>',
            'text/html',
          ),
        });
        queueMicrotask(() => node.dispatchEvent(new Event('load')));
      }
      return result;
    });
    await runAutoScan();
    const el = document.getElementById('a11y-page-summary-app');
    expect(el?.querySelector('.callout-warning')).not.toBeNull();
    expect(el?.textContent).toContain('2× Minor');
    expect(el?.textContent).toContain('1× Serious');
  });

  describe('with an own rule replaced by a provider', () => {
    function setupReplacement(providerResponse: {
      ok: boolean;
      status: number;
      json: () => Promise<unknown>;
    }): HTMLElement {
      const el = setupAppElement({ hasDeveloperCornerAccess: '1' });
      el.dataset['issueProviders'] = '{"shop":"/shop-issues"}';
      el.dataset['replacedRules'] = '{"a11y-img-alt-filename":"shop"}';
      (global as unknown as Record<string, unknown>).fetch = jest.fn().mockResolvedValue(providerResponse);
      const origAppend = Node.prototype.appendChild;
      jest.spyOn(document.body, 'appendChild').mockImplementation(function (this: Node, node: Node): Node {
        const result = origAppend.call(this, node);
        if (node instanceof HTMLIFrameElement) {
          Object.defineProperty(node, 'contentDocument', {
            value: new DOMParser().parseFromString(
              '<html><body><img src="b.jpg" alt="IMG_1234"></body></html>',
              'text/html',
            ),
          });
          queueMicrotask(() => node.dispatchEvent(new Event('load')));
        }
        return result;
      });
      MockAxeEngine.mockImplementation(
        () => ({ run: jest.fn().mockResolvedValue(EMPTY_RESULT) }) as unknown as AxeEngine,
      );
      return el;
    }

    it('does not count the note of a provider, e.g. the findings in other languages', async () => {
      const el = setupReplacement({
        ok: true,
        status: 200,
        json: async () => [
          makeIssue('critical', 'shop-rule'),
          { ...makeIssue('minor', 'shop/other-languages'), nodes: [], note: true, count: 3 },
        ],
      });
      await runAutoScan();
      expect(el.textContent).toContain('1× Critical');
      expect(el.textContent).not.toContain('Minor');
    });

    it('fetches the provider again with the same URL, so a recheck keeps the language limit', async () => {
      const el = setupReplacement({ ok: true, status: 200, json: async () => [] });
      el.dataset['issueProviders'] = '{"shop":"/shop-issues?id=42&languages=1"}';
      await runAutoScan();
      const fetchMock = (global as unknown as { fetch: jest.Mock }).fetch;
      fetchMock.mockClear();

      document.dispatchEvent(
        new CustomEvent('a11y-by-default:recheck-provider', { detail: { pageUid: 42, identifier: 'shop' } }),
      );
      await new Promise((resolve) => setTimeout(resolve, 0));

      expect(fetchMock).toHaveBeenCalledTimes(1);
      expect(fetchMock.mock.calls[0]?.[0]).toBe('/shop-issues?id=42&languages=1');
    });

    it('counts the provider issues instead of the replaced rule', async () => {
      const el = setupReplacement({
        ok: true,
        status: 200,
        json: async () => [
          {
            ...makeIssue('critical', 'shop-rule'),
            nodes: [
              {
                html: '<img src="b.jpg">',
                target: [],
                contentElementUid: 5,
                dataAvailable: false,
                imageCheck: { fileName: 'b.jpg' },
              },
            ],
          },
        ],
      });
      // The provider checks the stored data, so only a finding on a content element's image it reports is dropped.
      el.dataset['contentFacts'] = JSON.stringify({
        5: {
          headings: [],
          links: [],
          tables: [],
          images: [
            {
              hasAltData: true,
              alternative: 'IMG_1234',
              title: '',
              fileName: 'b.jpg',
              matchers: ['b.jpg'],
              isDecorative: false,
            },
          ],
        },
      });
      await runAutoScan();
      expect(el.textContent).toContain('1× Critical');
      expect(el.textContent).not.toContain('Serious');
    });

    it('keeps the replaced rule when the provider fails', async () => {
      const el = setupReplacement({ ok: false, status: 500, json: async () => ({}) });
      await runAutoScan();
      expect(el.textContent).toContain('1× Serious');
    });
  });

  it('renders an error callout when the scan engine throws', async () => {
    setupAppElement();
    MockAxeEngine.mockImplementation(
      () =>
        ({
          run: jest.fn().mockRejectedValue(new Error('axe-core crashed')),
        }) as unknown as AxeEngine,
    );
    await runAutoScan();
    const el = document.getElementById('a11y-page-summary-app');
    expect(el?.querySelector('.callout-danger')).not.toBeNull();
  });

  it('shows the translated error message with the technical cause when the scan fails', async () => {
    setupAppElement();
    MockAxeEngine.mockImplementation(
      () =>
        ({
          run: jest.fn().mockRejectedValue(new Error('axe-core crashed')),
        }) as unknown as AxeEngine,
    );
    await runAutoScan();
    const callout = document.getElementById('a11y-page-summary-app')?.querySelector('.callout-danger');
    expect(callout?.textContent).toContain('The scan could not be completed.');
    expect(callout?.textContent).toContain('axe-core crashed');
  });

  it('gives the hidden preview iframe a translated title', () => {
    setupAppElement();
    MockAxeEngine.mockImplementation(
      () => ({ run: jest.fn().mockReturnValue(new Promise(() => {})) }) as unknown as AxeEngine,
    );
    runAutoScan();
    expect(document.querySelector('iframe')?.title).toBe('Accessibility scan preview');
  });

  it('lays the scanned page out at a desktop width, outside the visible area', () => {
    setupAppElement();
    MockAxeEngine.mockImplementation(
      () => ({ run: jest.fn().mockReturnValue(new Promise(() => {})) }) as unknown as AxeEngine,
    );
    runAutoScan();
    const iframe = document.querySelector('iframe');
    expect(iframe?.style.width).toBe('1280px');
    expect(iframe?.style.height).toBe('800px');
    expect(iframe?.style.left).toBe('-10000px');
  });

  it('removes the iframe from the DOM after the scan completes', async () => {
    setupAppElement();
    await runAutoScan();
    expect(document.querySelectorAll('iframe').length).toBe(0);
  });

  it('removes the iframe even when the scan fails', async () => {
    setupAppElement();
    MockAxeEngine.mockImplementation(
      () =>
        ({
          run: jest.fn().mockRejectedValue(new Error('failed')),
        }) as unknown as AxeEngine,
    );
    await runAutoScan();
    expect(document.querySelectorAll('iframe').length).toBe(0);
  });

  it('dispatches the unfiltered scan result with the scan-finished event once', async () => {
    setupAppElement({
      classificationRules: JSON.stringify({
        'editor-rule': { responsibility: 'editor', hint: 'Editor hint' },
        'developer-rule': { responsibility: 'developer', hint: 'Developer hint' },
      }),
      hasDeveloperCornerAccess: '0',
    });
    MockAxeEngine.mockImplementation(
      () =>
        ({
          run: jest.fn().mockResolvedValue({
            ...EMPTY_RESULT,
            violations: [makeIssue('critical', 'editor-rule'), makeIssue('serious', 'developer-rule')],
          }),
        }) as unknown as AxeEngine,
    );
    const listener = jest.fn();
    document.addEventListener('a11y-by-default:scan-finished', listener);
    await runAutoScan();
    document.removeEventListener('a11y-by-default:scan-finished', listener);

    expect(listener).toHaveBeenCalledTimes(1);
    const detail = (listener.mock.calls[0][0] as CustomEvent).detail;
    expect(detail.pageUid).toBe(42);
    expect(detail.result.violations.map((issue: AccessibilityIssue) => issue.id)).toEqual([
      'editor-rule',
      'developer-rule',
    ]);
  });

  it('hands the findings of the editor with their classification to the lists, whatever the access', async () => {
    setupAppElement({
      classificationRules: JSON.stringify({
        'editor-rule': { responsibility: 'editor', hint: 'Editor hint' },
        'developer-rule': { responsibility: 'developer', hint: 'Developer hint' },
        'image-check/other-languages': { responsibility: 'editor', hint: 'Note' },
      }),
      hasDeveloperCornerAccess: '1',
    });
    MockAxeEngine.mockImplementation(
      () =>
        ({
          run: jest.fn().mockResolvedValue({
            ...EMPTY_RESULT,
            violations: [
              makeIssue('critical', 'editor-rule'),
              makeIssue('serious', 'developer-rule'),
              { ...makeIssue('minor', 'image-check/other-languages'), nodes: [], note: true, count: 3 },
            ],
          }),
        }) as unknown as AxeEngine,
    );
    const listener = jest.fn();
    document.addEventListener('a11y-by-default:scan-finished', listener);
    await runAutoScan();
    document.removeEventListener('a11y-by-default:scan-finished', listener);

    const detail = (listener.mock.calls[0][0] as CustomEvent).detail;
    expect(detail.editorFindings).toEqual([
      {
        issue: expect.objectContaining({ id: 'editor-rule' }),
        classification: { responsibility: 'editor', hint: 'Editor hint', contentElementUid: 1 },
      },
    ]);
  });

  it('dispatches the scan-finished event after the summary is rendered', async () => {
    setupAppElement();
    let renderedAtDispatch = false;
    const listener = (): void => {
      renderedAtDispatch = document.getElementById('a11y-page-summary-app')?.querySelector('.callout-success') !== null;
    };
    document.addEventListener('a11y-by-default:scan-finished', listener);
    await runAutoScan();
    document.removeEventListener('a11y-by-default:scan-finished', listener);

    expect(renderedAtDispatch).toBe(true);
  });

  it('does not dispatch the scan-finished event when the scan fails', async () => {
    setupAppElement();
    MockAxeEngine.mockImplementation(
      () => ({ run: jest.fn().mockRejectedValue(new Error('axe-core crashed')) }) as unknown as AxeEngine,
    );
    const listener = jest.fn();
    document.addEventListener('a11y-by-default:scan-finished', listener);
    await runAutoScan();
    document.removeEventListener('a11y-by-default:scan-finished', listener);

    expect(listener).not.toHaveBeenCalled();
  });

  it('hides developer-only issues from the summary without developer corner access', async () => {
    setupAppElement({
      classificationRules: JSON.stringify({
        'editor-rule': { responsibility: 'editor', hint: 'Editor hint' },
        'developer-rule': { responsibility: 'developer', hint: 'Developer hint' },
      }),
      hasDeveloperCornerAccess: '0',
    });
    MockAxeEngine.mockImplementation(
      () =>
        ({
          run: jest.fn().mockResolvedValue({
            ...EMPTY_RESULT,
            violations: [makeIssue('critical', 'editor-rule'), makeIssue('serious', 'developer-rule')],
          }),
        }) as unknown as AxeEngine,
    );
    await runAutoScan();
    const el = document.getElementById('a11y-page-summary-app');
    expect(el?.querySelector('.text-bg-danger')).not.toBeNull();
    expect(el?.querySelector('.a11y-severity-serious')).toBeNull();
  });

  it('shows developer issues in the summary with developer corner access', async () => {
    setupAppElement({
      classificationRules: JSON.stringify({
        'editor-rule': { responsibility: 'editor', hint: 'Editor hint' },
        'developer-rule': { responsibility: 'developer', hint: 'Developer hint' },
      }),
      hasDeveloperCornerAccess: '1',
    });
    MockAxeEngine.mockImplementation(
      () =>
        ({
          run: jest.fn().mockResolvedValue({
            ...EMPTY_RESULT,
            violations: [makeIssue('critical', 'editor-rule'), makeIssue('serious', 'developer-rule')],
          }),
        }) as unknown as AxeEngine,
    );
    await runAutoScan();
    const el = document.getElementById('a11y-page-summary-app');
    expect(el?.querySelector('.text-bg-danger')).not.toBeNull();
    expect(el?.querySelector('.a11y-severity-serious')).not.toBeNull();
  });
});

describe('editorFindings', () => {
  it('keeps the findings the classifier gives the editor, in their order, with the classification', () => {
    const classifier = new ViolationClassifier({
      ...TEST_CLASSIFICATION_RULES,
      'developer-rule': { responsibility: 'developer', hint: 'Developer hint' },
      'page-rule': { responsibility: 'editor', hint: 'Page hint' },
    });
    const pageIssue = { ...makeIssue('moderate', 'page-rule'), nodes: [] };

    const findings = editorFindings(
      [makeIssue('serious'), makeIssue('critical', 'developer-rule'), makeIssue('minor', 'unknown-rule'), pageIssue],
      classifier,
    );

    expect(findings.map((finding) => finding.issue.id)).toEqual(['test-rule', 'page-rule']);
    expect(findings[1]?.classification).toEqual({ responsibility: 'editor', hint: 'Page hint' });
  });
});
