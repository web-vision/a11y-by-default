import { onRecheck, onScanFailed, onScanFinished } from '../../src/imagecheck/ImageFindings';
import { buildImageFindingsModel } from '../../src/imagecheck/imageFindingsModel';
import { renderImageFindings } from '../../src/imagecheck/imageFindingsView';
import type { AccessibilityIssue, EditorFinding, ScanResult } from '../../src/types';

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
      'list.language': 'Language: %s',
      'list.page': 'Page',
      'list.element.uid': 'Content element %d',
      'module.results.editContentElement': 'Edit content element %s',
      'panel.incomplete': 'Incomplete.',
      'panel.fromDefaultLanguage': 'Comes from the <default> language record.',
      'list.otherLanguages.one': '1 more finding in another language',
      'list.otherLanguages.many': '%d more findings in other languages',
      'recheck.done': 'Checked again. Image findings: %d',
      'recheck.failed': 'Could not be checked again.',
      'elementHint.one': '1 accessibility finding',
      'elementHint.many': '%d accessibility findings',
      'module.filters.severity.moderate': 'Moderate',
      'module.filters.severity.serious': 'Serious',
      'module.filters.severity.minor': 'Minor',
    },
  };
  document.body.innerHTML = `<div data-a11y-summary-status></div>
    <div data-a11y-image-findings data-page-uid="2" aria-busy="true"><div data-a11y-image-findings-body></div>
      <button type="button" class="btn disabled" aria-disabled="true" data-a11y-image-findings-recheck data-label-idle="Check again" data-label-busy="Checking…"><span data-a11y-image-findings-recheck-label>Check again</span></button>
      <span data-a11y-image-findings-other-languages hidden></span>
      <div role="status" data-a11y-image-findings-live></div></div>
    <div id="element-tt_content-5"><div class="t3-page-ce-element">Preview</div></div>
    <div id="element-tt_content-8"><div class="t3-page-ce-element">Preview</div></div>`;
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

function otherLanguages(count: number): AccessibilityIssue {
  return { ...imageIssue('image-check/other-languages', 'minor', 0), nodes: [], note: true, count };
}

describe('findings in other languages', () => {
  const note = (): HTMLElement | null => document.querySelector('[data-a11y-image-findings-other-languages]');

  it('takes the number from the note of the server and counts it as no finding', () => {
    const model = buildImageFindingsModel(
      result([imageIssue('image-check/missing-alt-text', 'serious', 5), otherLanguages(2)]),
    );

    expect(model).toMatchObject({ count: 1, otherLanguages: 2 });
    expect(model.groups).toHaveLength(1);
  });

  it('knows no other languages without a note and ignores a broken count', () => {
    expect(buildImageFindingsModel(result([])).otherLanguages).toBe(0);
    expect(buildImageFindingsModel(result([otherLanguages(-4)])).otherLanguages).toBe(0);
  });

  it('says how many findings are in other languages in the footer', () => {
    onScanFinished({ pageUid: 2, result: result([otherLanguages(2)]) });

    expect(note()?.hidden).toBe(false);
    expect(note()?.textContent).toBe('2 more findings in other languages');
  });

  it('uses the singular for one finding and hides the note when there is none', () => {
    onScanFinished({ pageUid: 2, result: result([otherLanguages(1)]) });
    expect(note()?.textContent).toBe('1 more finding in another language');

    onScanFinished({ pageUid: 2, result: result([]) });
    expect(note()?.hidden).toBe(true);
    expect(note()?.textContent).toBe('');
  });

  it('hides the note when the scan failed', () => {
    onScanFinished({ pageUid: 2, result: result([otherLanguages(2)]) });
    onScanFailed({ pageUid: 2 });

    expect(note()?.hidden).toBe(true);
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

  function inLanguage(uid: number, language: string): AccessibilityIssue {
    const issue = imageIssue('image-check/missing-alt-text', 'serious', uid);
    (issue.nodes[0] as unknown as { imageCheck: { language: string } }).imageCheck.language = language;
    return issue;
  }

  it('labels every finding with its language when the list holds several languages', () => {
    const html = renderImageFindings(
      buildImageFindingsModel(result([inLanguage(5, 'English'), inLanguage(8, 'Ger<man>')])),
    );

    expect(html).toContain('Language: English');
    expect(html).toContain('Language: Ger&lt;man&gt;');
  });

  it('leaves the language out when all findings are in one language', () => {
    const html = renderImageFindings(
      buildImageFindingsModel(result([inLanguage(5, 'German'), inLanguage(8, 'German')])),
    );

    expect(html).not.toContain('Language:');
  });

  it('says that a finding has to be fixed in the default language record', () => {
    const fromDefault = imageIssue('image-check/missing-alt-text', 'serious', 5);
    (
      fromDefault.nodes[0] as unknown as { imageCheck: { fromDefaultLanguage: boolean } }
    ).imageCheck.fromDefaultLanguage = true;
    const model = buildImageFindingsModel(
      result([fromDefault, imageIssue('image-check/missing-alt-text', 'serious', 8)]),
    );

    expect(model.groups.map((group) => group.findings[0]?.fromDefaultLanguage)).toEqual([true, false]);
    const html = renderImageFindings(model);
    expect(html.match(/Comes from the &lt;default&gt; language record\./g)).toHaveLength(1);
    expect(html).toContain('Alt text is missing (Comes from the &lt;default&gt; language record.)');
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

describe('findings at the content element', () => {
  const two = (): ScanResult =>
    result([
      imageIssue('image-check/missing-alt-text', 'serious', 5),
      imageIssue('image-check/suspicious-alt-text', 'minor', 5),
      imageIssue('image-check/missing-alt-text', 'serious', 99),
    ]);

  it('adds a collapsed disclosure with badges below the preview of an element with findings', () => {
    onScanFinished({ pageUid: 2, result: two() });

    const hint = document.querySelector('#element-tt_content-5 .t3-page-ce-element [data-a11y-element-hint]');
    const toggle = hint?.querySelector('button');
    expect(toggle?.getAttribute('aria-expanded')).toBe('false');
    expect(toggle?.textContent).toContain('2 accessibility findings');
    expect(toggle?.querySelectorAll('.badge')).toHaveLength(2);
    expect(hint?.querySelector('ul')?.hidden).toBe(true);
    expect(toggle?.getAttribute('aria-controls')).toBe(hint?.querySelector('ul')?.id);
    expect(hint?.querySelector('h2, h3, h4, [role="tab"]')).toBeNull();
    // Findings without an element on the page, and elements without findings, get nothing.
    expect(document.querySelector('#element-tt_content-8 [data-a11y-element-hint]')).toBeNull();
    expect(document.querySelectorAll('[data-a11y-element-hint]')).toHaveLength(1);
  });

  it('opens the list and keeps it open when the lists are built again', () => {
    onScanFinished({ pageUid: 2, result: two() });
    document.querySelector<HTMLElement>('[data-a11y-element-hint-toggle]')?.click();

    expect(document.querySelector('[data-a11y-element-hint] ul')?.hasAttribute('hidden')).toBe(false);

    const toggle = document.querySelector<HTMLElement>('[data-a11y-element-hint-toggle]');
    toggle?.focus();
    onScanFinished({ pageUid: 2, result: two() });

    expect(document.querySelectorAll('[data-a11y-element-hint]')).toHaveLength(1);
    expect(document.querySelector('[data-a11y-element-hint-toggle]')?.getAttribute('aria-expanded')).toBe('true');
    expect(document.activeElement).toBe(document.querySelector('[data-a11y-element-hint-toggle]'));
  });

  it('removes the notice when the element has no findings any more', () => {
    onScanFinished({ pageUid: 2, result: two() });
    onScanFinished({ pageUid: 2, result: result([]) });

    expect(document.querySelector('[data-a11y-element-hint]')).toBeNull();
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
    // Not announced a second time in the status of the summary: what is there is the announcement of the first
    // scan, which the summary replaces together with its status.
    expect(document.querySelectorAll('[data-a11y-image-findings-status]')).toHaveLength(1);
    expect(document.querySelector('[data-a11y-image-findings-status]')?.textContent).toBe('Image findings: 0');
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

function scanIssue(id: string, impact: string, uid?: number): AccessibilityIssue {
  return {
    id,
    impact,
    description: `Description of ${id}`,
    help: `Help <${id}>`,
    helpUrl: 'https://dequeuniversity.com/rules/axe/4.10/' + id,
    tags: [],
    nodes:
      uid === undefined
        ? [{ html: '<html>', target: ['html'] }]
        : [{ html: '<h2></h2>', target: ['h2'], contentElementUid: uid, dataAvailable: false }],
  };
}

function forEditor(issue: AccessibilityIssue, uid?: number): EditorFinding {
  return {
    issue,
    classification: {
      responsibility: 'editor',
      hint: `Hint for <${issue.id}>`,
      ...(uid !== undefined ? { contentElementUid: uid } : {}),
    },
  };
}

describe('editorial findings of the scan', () => {
  beforeEach(() => {
    (window as unknown as Record<string, unknown>).TYPO3 = {
      ...((window as unknown as Record<string, unknown>).TYPO3 as Record<string, unknown>),
      settings: { FormEngine: { moduleUrl: '/typo3/record/edit?token=1' } },
    };
  });

  it('puts a scan finding of the editor into the group of its content element, next to the image findings', () => {
    const heading = scanIssue('heading-order', 'moderate', 5);
    const model = buildImageFindingsModel(result([imageIssue('image-check/missing-alt-text', 'serious', 5), heading]), [
      forEditor(heading, 5),
    ]);

    expect(model.count).toBe(2);
    expect(model.groups).toHaveLength(1);
    expect(model.groups[0]?.findings.map((finding) => finding.message)).toEqual([
      'Alt text is missing',
      'Help <heading-order>',
    ]);
    expect(model.groups[0]?.findings[1]).toMatchObject({ hint: 'Hint for <heading-order>', editable: true });
  });

  it('collects the findings without a content element in a group of the page, without an edit link', () => {
    const noH1 = scanIssue('page-has-heading-one', 'moderate');
    const model = buildImageFindingsModel(result([noH1]), [forEditor(noH1)]);

    expect(model.count).toBe(1);
    expect(model.groups).toHaveLength(1);
    expect(model.groups[0]).toMatchObject({ page: true, contentElementUid: 0 });
    const html = renderImageFindings(model);
    expect(html).toContain('>Page</h3>');
    expect(html).toContain('Help &lt;page-has-heading-one&gt;');
    expect(html).toContain('Hint for &lt;page-has-heading-one&gt;');
    expect(html).toContain('Moderate');
    expect(html).not.toContain('edit[');
  });

  it('keeps the page apart from the image findings without a content element', () => {
    const noH1 = scanIssue('page-has-heading-one', 'moderate');
    const model = buildImageFindingsModel(result([imageIssue('image-check/missing-alt-text', 'serious', 0), noH1]), [
      forEditor(noH1),
    ]);

    expect(model.groups).toHaveLength(2);
    const html = renderImageFindings(model);
    expect(html).toContain('Other records');
    expect(html).toContain('>Page</h3>');
  });

  it('offers the edit link of the content element for a scan finding', () => {
    const heading = scanIssue('heading-order', 'moderate', 5);
    const html = renderImageFindings(buildImageFindingsModel(result([heading]), [forEditor(heading, 5)]));

    expect(html).toContain('edit[tt_content][5]=edit');
    expect(html).toContain('>Content element 5</h3>');
  });

  it('lists a finding of the image data once, even when the summary hands it in as editor finding', () => {
    const image = imageIssue('image-check/missing-alt-text', 'serious', 5);
    const model = buildImageFindingsModel(result([image]), [forEditor(image, 5)]);

    expect(model.count).toBe(1);
  });

  it('fills the list from the editor findings of the event and counts them in the status', () => {
    const heading = scanIssue('heading-order', 'moderate', 5);
    const developer = scanIssue('region', 'moderate');
    onScanFinished({
      pageUid: 2,
      result: result([imageIssue('image-check/missing-alt-text', 'serious', 8), heading, developer]),
      editorFindings: [forEditor(heading, 5)],
    });

    const body = document.querySelector('[data-a11y-image-findings-body]');
    expect(body?.textContent).toContain('Help <heading-order>');
    expect(body?.textContent).not.toContain('Help <region>');
    expect(document.querySelector('[data-a11y-image-findings-status]')?.textContent).toBe('Image findings: 2');
  });

  it('counts the scan findings in the notice at the content element', () => {
    const heading = scanIssue('heading-order', 'moderate', 5);
    onScanFinished({
      pageUid: 2,
      result: result([imageIssue('image-check/missing-alt-text', 'serious', 5), heading]),
      editorFindings: [forEditor(heading, 5)],
    });

    const hint = document.querySelector('#element-tt_content-5 [data-a11y-element-hint]');
    expect(hint?.querySelector('button')?.textContent).toContain('2 accessibility findings');
    expect(hint?.querySelector('ul')?.textContent).toContain('Hint for <heading-order>');
  });

  it('shows only the image findings when the event has no editor findings', () => {
    onScanFinished({
      pageUid: 2,
      result: result([
        imageIssue('image-check/missing-alt-text', 'serious', 5),
        scanIssue('heading-order', 'moderate', 5),
      ]),
    });

    expect(document.querySelectorAll('[data-a11y-image-findings-body] li li')).toHaveLength(1);
  });
});
