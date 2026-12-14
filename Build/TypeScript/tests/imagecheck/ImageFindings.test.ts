import { onRecheck, onScanFailed, onScanFinished } from '../../src/imagecheck/ImageFindings';
import { buildImageFindingsModel } from '../../src/imagecheck/imageFindingsModel';
import { renderImageFindings } from '../../src/imagecheck/imageFindingsView';
import type { AccessibilityIssue, ScanResult } from '../../src/types';

function imageIssue(id: string, impact: string, uid: number, editable = true): AccessibilityIssue {
  return {
    id,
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
        imageCheck: {
          contentElement: `Element ${uid}`,
          fileName: 'a<b>.jpg',
          message: 'Alt text is missing',
          editable,
        },
      } as AccessibilityIssue['nodes'][number],
    ],
  };
}

function result(violations: AccessibilityIssue[], failedProviders: string[] = []): ScanResult {
  return { violations, incomplete: [], passes: [], url: '', failedProviders };
}

beforeEach(() => {
  (window as unknown as Record<string, unknown>).TYPO3 = {
    lang: {
      'list.empty': 'No findings in the image data.',
      'list.status': 'Image findings: %d',
      'list.loadFailed': 'Not checked.',
      'list.scanFailed': 'Scan failed.',
      'list.element': 'Content element "%s"',
      'list.element.other': 'Other records',
      'list.file': 'File: %s',
      'panel.incomplete': 'Incomplete.',
      'recheck.done': 'Checked again. Image findings: %d',
      'recheck.failed': 'Could not be checked again.',
      'module.filters.severity.serious': 'Serious',
      'module.filters.severity.minor': 'Minor',
    },
  };
  document.body.innerHTML = `<div data-a11y-summary-status></div>
    <div data-a11y-image-findings data-page-uid="2" aria-busy="true"><div data-a11y-image-findings-body></div>
      <button type="button" class="btn disabled" aria-disabled="true" data-a11y-image-findings-recheck data-label-idle="Check again" data-label-busy="Checking…"><span data-a11y-image-findings-recheck-label>Check again</span></button>
      <div role="status" data-a11y-image-findings-live></div></div>`;
});

describe('image findings model', () => {
  it('ignores findings of the scan engine and groups the rest per content element, worst first', () => {
    const model = buildImageFindingsModel(
      result([
        imageIssue('image-alt', 'critical', 1),
        imageIssue('image-check/suspicious-alt-text', 'minor', 5),
        imageIssue('image-check/missing-alt-text', 'serious', 5),
      ]),
    );

    expect(model.count).toBe(2);
    expect(model.groups).toHaveLength(1);
    expect(model.groups[0]?.findings.map((finding) => finding.impact)).toEqual(['serious', 'minor']);
  });

  it('knows the incomplete marker and a failed provider', () => {
    const model = buildImageFindingsModel(
      result([{ ...imageIssue('image-check/incomplete', 'moderate', 0), nodes: [] }], ['image-check']),
    );

    expect(model).toMatchObject({ count: 0, incomplete: true, providerFailed: true });
  });
});

describe('image findings view', () => {
  it('escapes values and offers the edit link only where editable', () => {
    const html = renderImageFindings(
      buildImageFindingsModel(result([imageIssue('image-check/missing-alt-text', 'serious', 5, false)])),
    );

    expect(html).toContain('a&lt;b&gt;.jpg');
    expect(html).not.toContain('edit[');
    expect(html).toContain('<h3');
  });

  it('never says "no findings" next to a failure notice', () => {
    const html = renderImageFindings(buildImageFindingsModel(result([], ['image-check'])));

    expect(html).toContain('Not checked.');
    expect(html).not.toContain('No findings in the image data.');
  });
});

describe('image findings events', () => {
  it('fills the list and announces the count in the summary status', () => {
    onScanFinished({ pageUid: 2, result: result([imageIssue('image-check/missing-alt-text', 'serious', 5)]) });

    expect(document.querySelector('[data-a11y-image-findings]')?.getAttribute('aria-busy')).toBe('false');
    expect(document.querySelector('[data-a11y-image-findings] li')).not.toBeNull();
    expect(document.querySelector('[data-a11y-summary-status] .visually-hidden')?.textContent).toBe(
      'Image findings: 1',
    );
  });

  it('ignores a scan of another page', () => {
    onScanFinished({ pageUid: 3, result: result([]) });

    expect(document.querySelector('[data-a11y-image-findings]')?.getAttribute('aria-busy')).toBe('true');
  });

  it('shows the failed scan', () => {
    onScanFailed({ pageUid: 2 });

    expect(document.querySelector('[data-a11y-image-findings]')?.textContent).toContain('Scan failed.');
  });
});

describe('check again', () => {
  const button = (): HTMLButtonElement =>
    document.querySelector<HTMLButtonElement>('[data-a11y-image-findings-recheck]') as HTMLButtonElement;
  const container = (): HTMLElement => document.querySelector<HTMLElement>('[data-a11y-image-findings]') as HTMLElement;

  it('is not usable before the first scan has finished', () => {
    const listener = jest.fn();
    document.addEventListener('a11y-by-default:recheck-provider', listener);
    onRecheck(container());
    document.removeEventListener('a11y-by-default:recheck-provider', listener);

    expect(listener).not.toHaveBeenCalled();
    expect(button().getAttribute('aria-disabled')).toBe('true');
  });

  it('asks for the provider, marks the work and keeps the button focusable', () => {
    onScanFinished({ pageUid: 2, result: result([]) });
    expect(button().getAttribute('aria-disabled')).toBe('false');
    const listener = jest.fn();
    document.addEventListener('a11y-by-default:recheck-provider', listener);
    button().focus();

    onRecheck(container());
    onRecheck(container());
    document.removeEventListener('a11y-by-default:recheck-provider', listener);

    expect(listener).toHaveBeenCalledTimes(1);
    expect((listener.mock.calls[0]?.[0] as CustomEvent).detail).toEqual({ pageUid: 2, identifier: 'image-check' });
    expect(container().getAttribute('aria-busy')).toBe('true');
    expect(button().disabled).toBe(false);
    expect(button().getAttribute('aria-disabled')).toBe('true');
    expect(button().textContent).toBe('Checking…');
    expect(document.activeElement).toBe(button());
  });

  it('shows the new list and announces the result in the live region', () => {
    onScanFinished({ pageUid: 2, result: result([]) });
    onRecheck(container());

    onScanFinished({ pageUid: 2, result: result([imageIssue('image-check/missing-alt-text', 'serious', 5)]) });

    expect(container().getAttribute('aria-busy')).toBe('false');
    expect(button().textContent).toBe('Check again');
    expect(button().getAttribute('aria-disabled')).toBe('false');
    expect(container().querySelector('[data-a11y-image-findings-live]')?.textContent).toBe(
      'Checked again. Image findings: 1',
    );
    // Not announced a second time in the status of the summary.
    expect(document.querySelector('[data-a11y-image-findings-status]')).toBeNull();
  });

  it('says so when the data could not be fetched', () => {
    onScanFinished({ pageUid: 2, result: result([]) });
    onRecheck(container());

    onScanFinished({ pageUid: 2, result: result([], ['image-check']) });

    expect(container().querySelector('[data-a11y-image-findings-live]')?.textContent).toBe(
      'Could not be checked again.',
    );
  });

  it('keeps the list when there is no scan to refresh', () => {
    onScanFinished({ pageUid: 2, result: result([imageIssue('image-check/missing-alt-text', 'serious', 5)]) });
    onRecheck(container());

    onScanFailed({ pageUid: 2 });

    expect(container().querySelector('li')).not.toBeNull();
    expect(container().getAttribute('aria-busy')).toBe('false');
    expect(container().querySelector('[data-a11y-image-findings-live]')?.textContent).toBe(
      'Could not be checked again.',
    );
  });
});
