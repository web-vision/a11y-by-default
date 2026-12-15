jest.mock('../src/engines/AxeEngine');

import { AxeEngine } from '../src/engines/AxeEngine';
import { onRecheck, onScanFinished } from '../src/imagecheck/ImageFindings';
import { findColumnHeader, placeInColumn } from '../src/PageLayoutColumns';
import {
  listenForReportedCounts,
  placeColumnSummaries,
  readSettings,
  recheckProvider,
  runAutoScan,
  summaryElements,
} from '../src/PageLayoutSummary';
import type { AccessibilityIssue, ScanResult } from '../src/types';

const MockAxeEngine = jest.mocked(AxeEngine);

const EMPTY_RESULT: ScanResult = { violations: [], incomplete: [], passes: [], url: '', failedProviders: [] };

const PAGE = 2;

function makeIssue(impact: string, id = 'test-rule'): AccessibilityIssue {
  return {
    id,
    impact,
    help: 'Fix this issue',
    helpUrl: 'https://example.com/rule',
    description: 'This is a test violation',
    tags: [],
    nodes: [{ html: '<img src="test.jpg">', target: ['img'], contentElementUid: 1, dataAvailable: false }],
  };
}

function imageIssue(uid: number, impact = 'serious'): AccessibilityIssue {
  return {
    id: 'image-check/missing-alt-text',
    impact,
    description: 'Alt text is missing',
    help: 'help',
    helpUrl: 'https://www.w3.org/WAI/tutorials/images/',
    tags: ['image-check'],
    nodes: [
      {
        html: '<img>',
        target: [],
        contentElementUid: uid,
        record: { table: 'sys_file_reference', uid: 9 },
        imageCheck: { contentElement: `Element ${uid}`, fileName: 'a.jpg', message: 'Alt text is missing' },
      } as AccessibilityIssue['nodes'][number],
    ],
  };
}

function otherLanguagesNote(count: number): AccessibilityIssue {
  return {
    ...makeIssue('minor', 'image-check/other-languages'),
    nodes: [],
    note: true,
    count,
  } as AccessibilityIssue;
}

/**
 * Same structure as Resources/Private/Partials/PageLayout/SummaryBlock.html with the list of the image
 * findings (Resources/Private/Partials/ImageCheck/Panel.html) in its details.
 */
function summaryBlock(language: number | null, title: string): string {
  const suffix = language === null ? '' : `-l${language}`;
  const languageAttributes = language === null ? 'data-language=""' : `data-language="${language}"`;
  const rules = JSON.stringify({ 'test-rule': { responsibility: 'editor', hint: 'Hint' } }).replace(/"/g, '&quot;');
  const providers = JSON.stringify({
    'image-check': `/issues?id=${PAGE}${language === null ? '' : `&languages=${language}&shown=0,1`}`,
  }).replace(/"/g, '&quot;');

  return `<div id="a11y-page-summary-app${suffix}" data-a11y-page-summary data-page-uid="${PAGE}" ${languageAttributes}
        data-language-title="${title}" data-preview-uri="/preview/${language ?? 'page'}" data-axe-js-url="/axe.min.js"
        data-module-url="/typo3/module?id=${PAGE}" data-content-facts="{}" data-classification-rules="${rules}"
        data-issue-providers="${providers}" data-replaced-rules="{}" data-has-developer-corner-access="1">
      ${title !== '' ? `<h2 class="h6" data-a11y-summary-language>${title}</h2>` : ''}
      <div class="callout callout-info d-block" data-a11y-summary>
        <div role="status" data-a11y-summary-status></div>
        <div id="a11y-summary-details-${PAGE}${suffix}" data-a11y-summary-details hidden>
          <div data-a11y-image-findings data-page-uid="${PAGE}" ${languageAttributes}
               data-group-heading-level="${language === null ? 3 : 4}" aria-busy="true">
            <div data-a11y-image-findings-body></div>
            <button type="button" class="btn disabled" aria-disabled="true" data-a11y-image-findings-recheck
                    data-label-idle="Check again" data-label-busy="Checking…"><span data-a11y-image-findings-recheck-label>Check again</span></button>
            ${language === null ? '<span data-a11y-image-findings-other-languages hidden></span>' : ''}
            <div role="status" data-a11y-image-findings-live></div>
          </div>
        </div>
      </div>
    </div>`;
}

/**
 * The language comparison view as TYPO3 13.4 and 14.3 draw it, as far as the summaries rely on it: one header
 * cell per language column.
 */
function setupComparisonView(columns: number[] = [0, 1]): void {
  const titles = ['English', 'German', 'French'];
  document.body.innerHTML = `<div data-a11y-column-summaries data-page-uid="${PAGE}">
      <p data-a11y-image-findings-other-languages data-page-uid="${PAGE}" hidden></p>
      ${[0, 1].map((language) => summaryBlock(language, titles[language] as string)).join('')}
    </div>
    <table><tr>${columns
      .map(
        (language) =>
          `<td class="t3-page-column t3-page-column-lang-name" data-language-uid="${language}"><h2>${titles[language]}</h2></td>`,
      )
      .join('')}</tr></table>
    <div id="element-tt_content-5"><div class="t3-page-ce-element">Preview</div></div>
    <div id="element-tt_content-6"><div class="t3-page-ce-element">Preview</div></div>
    <div id="element-tt_content-7"><div class="t3-page-ce-element">Preview</div></div>`;
}

const summary = (language: number): HTMLElement =>
  document.getElementById(`a11y-page-summary-app-l${language}`) as HTMLElement;
const status = (language: number): string =>
  summary(language).querySelector('[data-a11y-summary-status]')?.textContent ?? '';
const list = (language: number): HTMLElement =>
  summary(language).querySelector<HTMLElement>('[data-a11y-image-findings]') as HTMLElement;

function provide(issuesByLanguage: Record<string, AccessibilityIssue[] | null>): jest.Mock {
  const fetch = jest.fn((url: string) => {
    const language = /languages=(\d+)/.exec(url)?.[1] ?? '';
    const issues = issuesByLanguage[language] ?? [];
    return Promise.resolve(
      issuesByLanguage[language] === null ? { ok: false } : { ok: true, json: () => Promise.resolve(issues) },
    );
  });
  (window as unknown as Record<string, unknown>)['fetch'] = fetch;
  return fetch;
}

beforeEach(() => {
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
      'list.empty': 'No findings in the image data.',
      'list.status': 'Image findings: %d',
      'list.loadFailed': 'Not checked.',
      'list.scanFailed': 'Scan failed.',
      'list.element': 'Content element "%s"',
      'list.element.other': 'Other records',
      'list.file': 'File: %s',
      'list.language': 'Language: %s',
      'list.otherLanguages.one': '1 more finding in another language',
      'list.otherLanguages.many': '%d more findings in other languages',
      'recheck.done': 'Checked again. Image findings: %d',
      'recheck.failed': 'Could not be checked again.',
      'elementHint.one': '1 accessibility finding',
      'elementHint.many': '%d accessibility findings',
    },
  };
  const origAppend = Node.prototype.appendChild;
  jest.spyOn(document.body, 'appendChild').mockImplementation(function (this: Node, node: Node): Node {
    const appended = origAppend.call(this, node);
    if (node instanceof HTMLIFrameElement) {
      queueMicrotask(() => node.dispatchEvent(new Event('load')));
    }
    return appended;
  });
  MockAxeEngine.mockImplementation(() => ({ run: jest.fn().mockResolvedValue(EMPTY_RESULT) }) as unknown as AxeEngine);
  provide({});
});

afterEach(() => {
  jest.restoreAllMocks();
  document.body.innerHTML = '';
  delete (window as unknown as Record<string, unknown>)['fetch'];
});

describe('placing the summaries in their language columns', () => {
  it('moves every summary into the header of its column, below what the page module shows there', () => {
    setupComparisonView();

    placeColumnSummaries();

    expect(findColumnHeader(0)?.lastElementChild).toBe(summary(0));
    expect(findColumnHeader(1)?.lastElementChild).toBe(summary(1));
    expect(findColumnHeader(1)?.firstElementChild?.textContent).toBe('German');
    expect(document.querySelector('[data-a11y-column-summaries] [data-a11y-page-summary]')).toBeNull();
  });

  it('hides its own language heading in the column, where the column header names the language', () => {
    setupComparisonView();

    placeColumnSummaries();

    expect(summary(1).querySelector('[data-a11y-summary-language]')?.hasAttribute('hidden')).toBe(true);
    expect(findColumnHeader(1)?.querySelectorAll('h2:not([hidden])')).toHaveLength(1);
  });

  it('leaves a summary above the page, with its language heading, when its column is not found', () => {
    setupComparisonView([0]);

    placeColumnSummaries();

    expect(findColumnHeader(0)?.contains(summary(0))).toBe(true);
    expect(summary(1).parentElement?.hasAttribute('data-a11y-column-summaries')).toBe(true);
    expect(summary(1).querySelector('[data-a11y-summary-language]')?.hasAttribute('hidden')).toBe(false);
    expect(placeInColumn(summary(1), 1)).toBe(false);
  });

  it('still scans a summary that stayed above the page', async () => {
    setupComparisonView([]);
    placeColumnSummaries();

    await runAutoScan();

    expect(status(0)).toContain('No accessibility issues found.');
    expect(status(1)).toContain('No accessibility issues found.');
  });

  it('does not touch the one summary above the page of the columns view', () => {
    document.body.innerHTML = `${summaryBlock(null, '')}
      <table><tr><td class="t3-page-column-lang-name" data-language-uid="0"></td></tr></table>`;
    const parent = document.getElementById('a11y-page-summary-app')?.parentElement;

    placeColumnSummaries();

    expect(document.getElementById('a11y-page-summary-app')?.parentElement).toBe(parent);
    expect(readSettings()?.language).toBeNull();
  });

  it('keeps the element ids unique', () => {
    setupComparisonView();
    placeColumnSummaries();

    const ids = [...document.querySelectorAll('[id]')].map((element) => element.id);

    expect(new Set(ids).size).toBe(ids.length);
    expect(summaryElements()).toHaveLength(2);
  });
});

describe('scanning the language columns', () => {
  it('scans the page of every column in its own language, one after the other', async () => {
    setupComparisonView();
    const scans: Array<{ src: string; framesAtOnce: number }> = [];
    MockAxeEngine.mockImplementation(
      (iframe: HTMLIFrameElement) =>
        ({
          run: jest.fn(async () => {
            scans.push({
              src: iframe.getAttribute('src') ?? '',
              framesAtOnce: document.querySelectorAll('iframe').length,
            });
            // Leaves room for a second scan to start, if the scans were not serialised.
            await new Promise((resolve) => setTimeout(resolve, 5));
            return EMPTY_RESULT;
          }),
        }) as unknown as AxeEngine,
    );

    await runAutoScan();

    expect(scans).toEqual([
      { src: '/preview/0', framesAtOnce: 1 },
      { src: '/preview/1', framesAtOnce: 1 },
    ]);
    expect(document.querySelector('iframe')).toBeNull();
  });

  it('shows every column as loading from the start, also the one scanned later', () => {
    setupComparisonView();

    void runAutoScan();

    expect(summary(0).querySelector('typo3-backend-progress-bar')).not.toBeNull();
    expect(summary(1).querySelector('typo3-backend-progress-bar')).not.toBeNull();
  });

  it('counts and colours every column on its own', async () => {
    setupComparisonView();
    MockAxeEngine.mockImplementation(
      (iframe: HTMLIFrameElement) =>
        ({
          run: jest.fn().mockResolvedValue({
            ...EMPTY_RESULT,
            violations: iframe.getAttribute('src') === '/preview/1' ? [makeIssue('serious'), makeIssue('serious')] : [],
          }),
        }) as unknown as AxeEngine,
    );

    await runAutoScan();

    expect(status(0)).toContain('No accessibility issues found.');
    expect(summary(0).querySelector('[data-a11y-summary]')?.classList.contains('callout-success')).toBe(true);
    expect(status(1)).toContain('2× Serious');
    expect(summary(1).querySelector('[data-a11y-summary]')?.classList.contains('callout-warning')).toBe(true);
  });

  it('fetches the image data of every column with the URL of that column', async () => {
    setupComparisonView();
    const fetch = provide({ '0': [], '1': [imageIssue(6)] });

    await runAutoScan();

    expect(fetch.mock.calls.map((call) => call[0])).toEqual([
      `/issues?id=${PAGE}&languages=0&shown=0,1`,
      `/issues?id=${PAGE}&languages=1&shown=0,1`,
    ]);
    expect(status(0)).toContain('No accessibility issues found.');
    expect(status(1)).toContain('1× Serious');
  });

  it('says in every status region which language it is about, for those who do not see the column', async () => {
    setupComparisonView();

    await runAutoScan();

    const prefix = summary(1).querySelector('[data-a11y-summary-status] > .visually-hidden');
    expect(prefix?.textContent).toBe('German: ');
    expect(summary(1).querySelector('[data-a11y-summary-status]')?.getAttribute('role')).toBe('status');
    expect(status(0).startsWith('English: ')).toBe(true);
  });

  it('names the language of the column in its events, and none for the summary above the page', async () => {
    setupComparisonView();
    const finished = jest.fn();
    document.addEventListener('a11y-by-default:scan-finished', finished);

    await runAutoScan();
    document.body.innerHTML = summaryBlock(null, '');
    await runAutoScan();
    document.removeEventListener('a11y-by-default:scan-finished', finished);

    const details = finished.mock.calls.map((call) => (call[0] as CustomEvent).detail as Record<string, unknown>);
    expect(details.map(({ pageUid, language }) => ({ pageUid, language }))).toEqual([
      { pageUid: PAGE, language: 0 },
      { pageUid: PAGE, language: 1 },
      { pageUid: PAGE, language: undefined },
    ]);
    expect('language' in (details[2] as Record<string, unknown>)).toBe(false);
  });

  it('keeps the other columns when the scan of one fails', async () => {
    setupComparisonView();
    const failed = jest.fn();
    document.addEventListener('a11y-by-default:scan-failed', failed);
    MockAxeEngine.mockImplementation(
      (iframe: HTMLIFrameElement) =>
        ({
          run:
            iframe.getAttribute('src') === '/preview/0'
              ? jest.fn().mockRejectedValue(new Error('broken'))
              : jest.fn().mockResolvedValue(EMPTY_RESULT),
        }) as unknown as AxeEngine,
    );

    await runAutoScan();
    document.removeEventListener('a11y-by-default:scan-failed', failed);

    expect(status(0)).toContain('The scan could not be completed.');
    expect(status(1)).toContain('No accessibility issues found.');
    expect((failed.mock.calls[0]?.[0] as CustomEvent).detail).toEqual({ pageUid: PAGE, language: 0 });
    expect(list(0).textContent).toContain('Scan failed.');
    expect(list(1).textContent).toContain('No findings in the image data.');
  });
});

describe('the lists of the language columns', () => {
  it('fills the list of the column that was scanned and no other', () => {
    setupComparisonView();

    onScanFinished({ pageUid: PAGE, language: 1, result: { ...EMPTY_RESULT, violations: [imageIssue(6)] } });

    expect(list(1).getAttribute('aria-busy')).toBe('false');
    expect(list(1).querySelectorAll('[data-a11y-image-findings-body] li li')).toHaveLength(1);
    expect(list(0).getAttribute('aria-busy')).toBe('true');
    expect(list(0).querySelector('li')).toBeNull();
  });

  it('lists the findings of the editor that the scan of each column found in that column', async () => {
    setupComparisonView();
    MockAxeEngine.mockImplementation(
      (iframe: HTMLIFrameElement) =>
        ({
          run: jest.fn().mockResolvedValue({
            ...EMPTY_RESULT,
            violations: iframe.getAttribute('src') === '/preview/1' ? [makeIssue('serious')] : [],
          }),
        }) as unknown as AxeEngine,
    );

    await runAutoScan();

    expect(list(1).querySelector('[data-a11y-image-findings-body]')?.textContent).toContain('Fix this issue');
    expect(list(1).querySelector('[data-a11y-image-findings-body]')?.textContent).toContain('Hint');
    expect(list(0).querySelector('[data-a11y-image-findings-body]')?.textContent).not.toContain('Fix this issue');
    expect(summary(1).querySelector('[data-a11y-image-findings-status]')?.textContent).toBe('Image findings: 1');
  });

  it('ignores a scan without a language, which belongs to a summary above the page', () => {
    setupComparisonView();

    onScanFinished({ pageUid: PAGE, result: { ...EMPTY_RESULT, violations: [imageIssue(6)] } });

    expect(list(0).getAttribute('aria-busy')).toBe('true');
    expect(list(1).getAttribute('aria-busy')).toBe('true');
  });

  it('puts the headings of the content elements below the heading of the list in the column', () => {
    setupComparisonView();

    onScanFinished({ pageUid: PAGE, language: 1, result: { ...EMPTY_RESULT, violations: [imageIssue(6)] } });

    expect(list(1).querySelector('h4')?.textContent).toContain('Element 6');
    expect(list(1).querySelector('h3')).toBeNull();
  });

  it('announces the count in the status of its own column', () => {
    setupComparisonView();

    onScanFinished({ pageUid: PAGE, language: 1, result: { ...EMPTY_RESULT, violations: [imageIssue(6)] } });

    expect(summary(1).querySelector('[data-a11y-image-findings-status]')?.textContent).toBe('Image findings: 1');
    expect(summary(0).querySelector('[data-a11y-image-findings-status]')).toBeNull();
  });

  it('shows the findings in languages no column shows once, above the columns', async () => {
    setupComparisonView();
    provide({ '0': [otherLanguagesNote(2)], '1': [imageIssue(6), otherLanguagesNote(2)] });
    const note = (): HTMLElement =>
      document.querySelector<HTMLElement>(
        '[data-a11y-column-summaries] > [data-a11y-image-findings-other-languages]',
      ) as HTMLElement;
    placeColumnSummaries();
    expect(note().hidden).toBe(true);

    await runAutoScan();

    expect(note().hidden).toBe(false);
    expect(note().textContent).toBe('2 more findings in other languages');
    expect(document.querySelectorAll('[data-a11y-image-findings-other-languages]')).toHaveLength(1);
    // The note is no finding of a column.
    expect(status(0)).toContain('No accessibility issues found.');
  });

  it('keeps the note hidden when no other language has findings', async () => {
    setupComparisonView();
    provide({ '0': [], '1': [imageIssue(6)] });

    await runAutoScan();

    expect(document.querySelector<HTMLElement>('[data-a11y-image-findings-other-languages]')?.hidden).toBe(true);
  });
});

describe('notices at the content elements of several columns', () => {
  it('keeps the notices of the other column when one column is built again', () => {
    setupComparisonView();
    onScanFinished({ pageUid: PAGE, language: 0, result: { ...EMPTY_RESULT, violations: [imageIssue(5)] } });
    onScanFinished({ pageUid: PAGE, language: 1, result: { ...EMPTY_RESULT, violations: [imageIssue(6)] } });

    onScanFinished({ pageUid: PAGE, language: 0, result: EMPTY_RESULT });

    expect(document.querySelector('#element-tt_content-5 [data-a11y-element-hint]')).toBeNull();
    expect(document.querySelector('#element-tt_content-6 [data-a11y-element-hint]')).not.toBeNull();
  });

  it('shows one notice at an element in "all languages", whose findings every column lists', () => {
    setupComparisonView();

    onScanFinished({ pageUid: PAGE, language: 0, result: { ...EMPTY_RESULT, violations: [imageIssue(7)] } });
    onScanFinished({ pageUid: PAGE, language: 1, result: { ...EMPTY_RESULT, violations: [imageIssue(7)] } });

    expect(document.querySelectorAll('#element-tt_content-7 [data-a11y-element-hint]')).toHaveLength(1);
    expect(document.querySelectorAll('#a11y-element-hint-list-7')).toHaveLength(1);
  });
});

describe('check again in a language column', () => {
  it('asks for the image data of its own column', () => {
    setupComparisonView();
    onScanFinished({ pageUid: PAGE, language: 1, result: EMPTY_RESULT });
    const listener = jest.fn();
    document.addEventListener('a11y-by-default:recheck-provider', listener);

    onRecheck(list(1));
    document.removeEventListener('a11y-by-default:recheck-provider', listener);

    expect((listener.mock.calls[0]?.[0] as CustomEvent).detail).toEqual({
      pageUid: PAGE,
      language: 1,
      identifier: 'image-check',
    });
    expect(listener).toHaveBeenCalledTimes(1);
    // The list of the other column has not been scanned yet and is left alone.
    expect(list(0).getAttribute('aria-busy')).toBe('true');
    expect(list(0).querySelector('[data-a11y-image-findings-live]')?.textContent).toBe('');
  });

  it('lets the other column be checked while one is busy', () => {
    setupComparisonView();
    onScanFinished({ pageUid: PAGE, language: 0, result: EMPTY_RESULT });
    onScanFinished({ pageUid: PAGE, language: 1, result: EMPTY_RESULT });
    const listener = jest.fn();
    document.addEventListener('a11y-by-default:recheck-provider', listener);

    onRecheck(list(1));
    onRecheck(list(0));
    document.removeEventListener('a11y-by-default:recheck-provider', listener);

    expect(listener).toHaveBeenCalledTimes(2);
  });

  it('fetches only the URL of that column and refreshes only its summary, without a new scan', async () => {
    setupComparisonView();
    provide({ '0': [], '1': [imageIssue(6)] });
    await runAutoScan();
    const fetch = provide({ '0': [imageIssue(5)], '1': [] });

    await recheckProvider('image-check', PAGE, 1);

    expect(fetch.mock.calls.map((call) => call[0])).toEqual([`/issues?id=${PAGE}&languages=1&shown=0,1`]);
    expect(status(1)).toContain('No accessibility issues found.');
    // Column 0 would have a finding now, but it was not asked.
    expect(status(0)).toContain('No accessibility issues found.');
    expect(MockAxeEngine).toHaveBeenCalledTimes(2);
  });

  it('announces the result in the live region of that column', async () => {
    setupComparisonView();
    provide({ '0': [], '1': [] });
    await runAutoScan();
    provide({ '0': [], '1': [imageIssue(6)] });
    onRecheck(list(1));

    await recheckProvider('image-check', PAGE, 1);

    expect(list(1).querySelector('[data-a11y-image-findings-live]')?.textContent).toBe(
      'Checked again. Image findings: 1',
    );
    expect(list(0).querySelector('[data-a11y-image-findings-live]')?.textContent).toBe('');
  });

  it('answers with scan-failed for a column without a summary', async () => {
    setupComparisonView();
    const failed = jest.fn();
    document.addEventListener('a11y-by-default:scan-failed', failed);

    await recheckProvider('image-check', PAGE, 2);
    document.removeEventListener('a11y-by-default:scan-failed', failed);

    expect((failed.mock.calls[0]?.[0] as CustomEvent).detail).toEqual({ pageUid: PAGE, language: 2 });
  });
});

describe('counts reported by a list in a language column', () => {
  it('replace the count of that column only', async () => {
    setupComparisonView();
    MockAxeEngine.mockImplementation(
      () =>
        ({
          run: jest.fn().mockResolvedValue({ ...EMPTY_RESULT, violations: [makeIssue('serious')] }),
        }) as unknown as AxeEngine,
    );
    listenForReportedCounts();
    await runAutoScan();

    document.dispatchEvent(
      new CustomEvent('a11y-by-default:summary-counts', {
        detail: { pageUid: PAGE, language: 1, source: 'list', counts: { moderate: 3 }, needsReview: 0 },
      }),
    );

    expect(status(1)).toContain('3× Moderate');
    expect(status(1)).not.toContain('Serious');
    expect(status(0)).toContain('1× Serious');
  });
});
