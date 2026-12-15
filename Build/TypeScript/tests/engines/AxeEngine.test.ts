import type { ContentFactsIndex } from '../../src/ContentFacts';
import { AxeEngine } from '../../src/engines/AxeEngine';

interface AxeWindow extends Window {
  axe?: { run: jest.Mock; configure?: jest.Mock };
}

function setupIframeWithAxe(bodyHtml: string, axeRun: jest.Mock): HTMLIFrameElement {
  const iframe = document.createElement('iframe');
  document.body.appendChild(iframe);

  const iframeDocument = iframe.contentDocument!;
  iframeDocument.body.innerHTML = bodyHtml;
  (iframe.contentWindow as AxeWindow).axe = { run: axeRun, configure: jest.fn() };

  jest.spyOn(iframeDocument.head, 'appendChild').mockImplementation((node) => {
    queueMicrotask(() => (node as HTMLScriptElement).onload?.(new Event('load')));
    return node;
  });

  return iframe;
}

function makeIndex(overrides: Partial<ContentFactsIndex> = {}): ContentFactsIndex {
  return {
    headings: [],
    links: [],
    images: [],
    tables: [],
    contentElementUids: new Set(),
    storedMarkup: new Map(),
    ...overrides,
  };
}

afterEach(() => {
  jest.restoreAllMocks();
  document.body.innerHTML = '';
});

describe('AxeEngine', () => {
  it('attaches a resolved contentElementUid to a node whose element correlates with known content', async () => {
    const axeRun = jest.fn().mockResolvedValue({
      violations: [
        {
          id: 'heading-order',
          impact: 'moderate',
          description: 'Ensure the order of headings is semantically correct',
          help: 'Heading levels should only increase by one',
          helpUrl: 'https://dequeuniversity.com/rules/axe/4.12/heading-order',
          tags: [],
          nodes: [{ html: '<h3 class="headline">Heeeheeeeeheee</h3>', target: ['h3'] }],
        },
      ],
      incomplete: [],
      passes: [],
      url: '',
    });
    const iframe = setupIframeWithAxe('<h1>Tset</h1><h3 class="headline">Heeeheeeeeheee</h3>', axeRun);
    const index = makeIndex({ headings: [{ text: 'Heeeheeeeeheee', contentElementUid: 52 }] });

    const engine = new AxeEngine(iframe, '/axe.min.js', index);
    const result = await engine.run();

    expect(result.violations[0]?.nodes[0]?.contentElementUid).toBe(52);
  });

  it('leaves contentElementUid unset when the element does not correlate with known content', async () => {
    const axeRun = jest.fn().mockResolvedValue({
      violations: [
        {
          id: 'link-name',
          impact: 'serious',
          description: 'Ensure links have discernible text',
          help: 'Links must have discernible text',
          helpUrl: 'https://dequeuniversity.com/rules/axe/4.12/link-name',
          tags: [],
          nodes: [{ html: '<a href="/" class="header__logo"></a>', target: ['.header__logo'] }],
        },
      ],
      incomplete: [],
      passes: [],
      url: '',
    });
    const iframe = setupIframeWithAxe('<a href="/" class="header__logo"></a>', axeRun);

    const engine = new AxeEngine(iframe, '/axe.min.js', makeIndex());
    const result = await engine.run();

    expect(result.violations[0]?.nodes[0]?.contentElementUid).toBeUndefined();
  });

  it('defaults to an empty content facts index when none is provided', async () => {
    const axeRun = jest.fn().mockResolvedValue({ violations: [], incomplete: [], passes: [], url: '' });
    const iframe = setupIframeWithAxe('<body></body>', axeRun);

    const engine = new AxeEngine(iframe, '/axe.min.js');
    await expect(engine.run()).resolves.toEqual({ violations: [], incomplete: [], passes: [], url: '' });
  });
});

describe('AxeEngine locale', () => {
  const originalFetch = global.fetch;
  const emptyResults = { violations: [], incomplete: [], passes: [], url: '' };

  function setupIframeWithConfigurableAxe(axeRun: jest.Mock, axeConfigure: jest.Mock): HTMLIFrameElement {
    const iframe = setupIframeWithAxe('<body></body>', axeRun);
    (iframe.contentWindow as AxeWindow).axe = { run: axeRun, configure: axeConfigure };
    return iframe;
  }

  afterEach(() => {
    global.fetch = originalFetch;
  });

  it('configures the locale before running the scan', async () => {
    const locale = { lang: 'de', rules: {} };
    global.fetch = jest.fn().mockResolvedValue({ ok: true, json: () => Promise.resolve(locale) });
    const axeRun = jest.fn().mockResolvedValue(emptyResults);
    const axeConfigure = jest.fn();
    const iframe = setupIframeWithConfigurableAxe(axeRun, axeConfigure);

    await new AxeEngine(iframe, '/axe.min.js', makeIndex(), '/axe-locales/de.json').run();

    expect(global.fetch).toHaveBeenCalledWith('/axe-locales/de.json');
    expect(axeConfigure).toHaveBeenCalledWith({ locale });
    expect(axeConfigure.mock.invocationCallOrder[0]).toBeLessThan(axeRun.mock.invocationCallOrder[0] ?? 0);
  });

  it('does not load a locale when none is given', async () => {
    global.fetch = jest.fn();
    const axeConfigure = jest.fn();
    const iframe = setupIframeWithConfigurableAxe(jest.fn().mockResolvedValue(emptyResults), axeConfigure);

    await new AxeEngine(iframe, '/axe.min.js', makeIndex()).run();

    expect(global.fetch).not.toHaveBeenCalled();
    expect(axeConfigure).not.toHaveBeenCalledWith(expect.objectContaining({ locale: expect.anything() }));
  });

  it('still scans with the English messages when the locale cannot be loaded', async () => {
    global.fetch = jest.fn().mockRejectedValue(new Error('Network error'));
    const axeRun = jest.fn().mockResolvedValue(emptyResults);
    const axeConfigure = jest.fn();
    const iframe = setupIframeWithConfigurableAxe(axeRun, axeConfigure);

    await expect(new AxeEngine(iframe, '/axe.min.js', makeIndex(), '/axe-locales/de.json').run()).resolves.toEqual(
      emptyResults,
    );
    expect(axeConfigure).not.toHaveBeenCalledWith(expect.objectContaining({ locale: expect.anything() }));
    expect(axeRun).toHaveBeenCalled();
  });

  it('still scans with the English messages when axe-core rejects the locale', async () => {
    global.fetch = jest.fn().mockResolvedValue({ ok: true, json: () => Promise.resolve({ checks: { unknown: {} } }) });
    const axeRun = jest.fn().mockResolvedValue(emptyResults);
    const axeConfigure = jest.fn((spec: { locale?: unknown }) => {
      if (spec.locale !== undefined) {
        throw new Error('Locale provided for unknown check: "unknown"');
      }
    });
    const iframe = setupIframeWithConfigurableAxe(axeRun, axeConfigure);

    await expect(new AxeEngine(iframe, '/axe.min.js', makeIndex(), '/axe-locales/de.json').run()).resolves.toEqual(
      emptyResults,
    );
    expect(axeRun).toHaveBeenCalled();
  });
});

describe('AxeEngine decorative rules', () => {
  const decorativeFact = {
    hasAltData: false,
    alternative: '',
    title: '',
    fileName: 'a.jpg',
    matchers: ['a.jpg'],
    isDecorative: true,
    contentElementUid: 7,
  };

  it('registers the decorative rules as axe custom rules before the run', async () => {
    const axeRun = jest.fn().mockResolvedValue({ violations: [], incomplete: [], passes: [], url: '' });
    const axeConfigure = jest.fn();
    const iframe = setupIframeWithAxe('<body></body>', axeRun);
    (iframe.contentWindow as AxeWindow).axe = { run: axeRun, configure: axeConfigure };

    await new AxeEngine(iframe, '/axe.min.js', makeIndex()).run();

    const spec = axeConfigure.mock.calls[0]?.[0] as { rules: Array<{ id: string }>; checks: unknown[] };
    expect(spec.rules.map((rule) => rule.id)).toEqual([
      'a11y-img-decorative-ignored',
      'a11y-img-alt-empty-not-decorative',
    ]);
    expect(spec.checks).toHaveLength(2);
    expect(axeConfigure.mock.invocationCallOrder[0]).toBeLessThan(axeRun.mock.invocationCallOrder[0] ?? 0);
  });

  it('keeps severity and labels of the module and resolves the content element of a decorative finding', async () => {
    const axeRun = jest.fn().mockResolvedValue({
      violations: [
        {
          id: 'a11y-img-decorative-ignored',
          impact: null,
          description: 'axe description',
          help: 'axe help',
          helpUrl: 'https://example.com',
          tags: [],
          nodes: [{ html: '<img src="/a.jpg" alt="Cat">', target: ['img'] }],
        },
      ],
      incomplete: [],
      passes: [],
      url: '',
    });
    const iframe = setupIframeWithAxe('<img src="/a.jpg" alt="Cat">', axeRun);

    const result = await new AxeEngine(
      iframe,
      '/axe.min.js',
      makeIndex({ images: [decorativeFact] }),
      '',
      (key) => `label:${key}`,
    ).run();

    expect(result.violations[0]).toMatchObject({
      impact: 'serious',
      help: 'label:rule.a11y-img-decorative-ignored.help',
    });
    expect(result.violations[0]?.nodes[0]).toMatchObject({ contentElementUid: 7, dataAvailable: true });
  });

  it('hands an axe image-alt finding on a decorative image to the developer', async () => {
    const axeRun = jest.fn().mockResolvedValue({
      violations: [
        {
          id: 'image-alt',
          impact: 'critical',
          description: 'd',
          help: 'h',
          helpUrl: 'u',
          tags: [],
          nodes: [{ html: '<img src="/a.jpg">', target: ['img'] }],
        },
      ],
      incomplete: [],
      passes: [],
      url: '',
    });
    const iframe = setupIframeWithAxe('<img src="/a.jpg">', axeRun);

    const result = await new AxeEngine(iframe, '/axe.min.js', makeIndex({ images: [decorativeFact] })).run();

    expect(result.violations[0]?.nodes[0]).toMatchObject({ contentElementUid: 7, dataAvailable: true });
  });

  it('names the stored file of the image an image-alt finding is matched to', async () => {
    const axeRun = jest.fn().mockResolvedValue({
      violations: [
        {
          id: 'image-alt',
          impact: 'critical',
          description: 'd',
          help: 'h',
          helpUrl: 'u',
          tags: [],
          nodes: [{ html: '<img src="/csm_a_123.jpg">', target: ['img'] }],
        },
      ],
      incomplete: [],
      passes: [],
      url: '',
    });
    const iframe = setupIframeWithAxe('<img src="/csm_a_123.jpg">', axeRun);
    const image = { ...decorativeFact, isDecorative: false, matchers: ['a.jpg', 'csm_a_123.jpg'] };

    const result = await new AxeEngine(iframe, '/axe.min.js', makeIndex({ images: [image] })).run();

    expect(result.violations[0]?.nodes[0]).toMatchObject({
      contentElementUid: 7,
      dataAvailable: false,
      fileName: 'a.jpg',
    });
  });
});
