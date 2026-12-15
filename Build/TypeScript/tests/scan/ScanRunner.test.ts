jest.mock('../../src/engines/AxeEngine');
jest.mock('../../src/engines/HtmlCsEngine');

import { AxeEngine } from '../../src/engines/AxeEngine';
import { HtmlCsEngine } from '../../src/engines/HtmlCsEngine';
import { ScanRunner } from '../../src/scan/ScanRunner';
import type { ModuleSettings, ScanEngine } from '../../src/types';

const settings: ModuleSettings = {
  pageUid: 1,
  previewUri: '/preview',
  contentMetadata: [],
  contentFacts: {},
  axeJsUrl: '/axe.js',
  axeLocaleUrl: '',
  htmlcsJsUrl: '/htmlcs.js',
  htmlcsLanguage: 'en',
  classificationRules: {},
  issueProviders: {},
  replacedRules: {},
};

const engineViolation = {
  id: 'image-alt',
  impact: 'critical',
  description: 'd',
  help: 'h',
  helpUrl: 'u',
  tags: [],
  nodes: [],
};

function mockIframeLoad(
  html = '<html><body><img src="a.jpg" alt="Cat" title="cat"><img src="b.jpg" alt="IMG_1234"></body></html>',
  responseStatus = 200,
): void {
  const origAppend = Node.prototype.appendChild;
  jest.spyOn(document.body, 'appendChild').mockImplementation(function (this: Node, node: Node): Node {
    const result = origAppend.call(this, node);
    if (node instanceof HTMLIFrameElement) {
      Object.defineProperty(node, 'contentDocument', {
        value: new DOMParser().parseFromString(html, 'text/html'),
      });
      Object.defineProperty(node, 'contentWindow', {
        value: { performance: { getEntriesByType: () => [{ responseStatus }] } },
      });
      queueMicrotask(() => node.dispatchEvent(new Event('load')));
    }
    return result;
  });
}

describe('ScanRunner', () => {
  beforeEach(() => {
    (window as unknown as Record<string, unknown>).TYPO3 = {
      lang: {
        'rule.a11y-redundant-img-title.help': 'Redundant title',
        'rule.a11y-img-alt-too-short.help': 'Too short',
      },
    };
    mockIframeLoad();
    const result = { violations: [engineViolation], incomplete: [], passes: [], url: '' };
    jest
      .mocked(AxeEngine)
      .mockImplementation(() => ({ run: jest.fn().mockResolvedValue(result) }) as unknown as AxeEngine);
    jest
      .mocked(HtmlCsEngine)
      .mockImplementation(() => ({ run: jest.fn().mockResolvedValue({ ...result }) }) as unknown as HtmlCsEngine);
  });

  afterEach(() => {
    jest.restoreAllMocks();
    document.querySelectorAll('iframe').forEach((f) => f.remove());
  });

  it.each<ScanEngine>(['axe', 'htmlcs'])('does not scan an error page of the preview with %s', async (engine) => {
    jest.restoreAllMocks();
    mockIframeLoad('<html><body><h1>Oops, an error occurred!</h1></body></html>', 500);

    await expect(new ScanRunner().run(settings, engine)).rejects.toMatchObject({ status: 500 });
    expect(AxeEngine).not.toHaveBeenCalled();
    expect(HtmlCsEngine).not.toHaveBeenCalled();
  });

  it.each<ScanEngine>(['axe', 'htmlcs'])(
    'lays the page out at a desktop width, outside the visible area, for %s',
    async (engine) => {
      const sizes: string[] = [];
      const engineImplementation = (iframe: HTMLIFrameElement): { run: jest.Mock } => ({
        run: jest.fn().mockImplementation(() => {
          sizes.push(`${iframe.style.width} ${iframe.style.height} ${iframe.style.left}`);
          return Promise.resolve({ violations: [], incomplete: [], passes: [], url: '' });
        }),
      });
      jest.mocked(AxeEngine).mockImplementation((iframe) => engineImplementation(iframe) as unknown as AxeEngine);
      jest.mocked(HtmlCsEngine).mockImplementation((iframe) => engineImplementation(iframe) as unknown as HtmlCsEngine);

      await new ScanRunner().run(settings, engine);

      expect(sizes).toEqual(['1280px 800px -10000px']);
    },
  );

  it.each<ScanEngine>(['axe', 'htmlcs'])('appends the own image rule issues for the %s engine', async (engine) => {
    const result = await new ScanRunner().run(settings, engine);

    expect(result.violations.map((v) => v.id)).toEqual([
      'image-alt',
      'a11y-redundant-img-title',
      'a11y-img-alt-too-short',
      'a11y-img-alt-filename',
    ]);
    expect(result.violations[1]?.help).toBe('Redundant title');
    expect(result.violations[2]?.help).toBe('Too short');
    expect(document.querySelector('iframe')).toBeNull();
  });

  describe('decorative images', () => {
    const decorativeSettings: ModuleSettings = {
      ...settings,
      contentFacts: {
        5: {
          headings: [],
          links: [],
          tables: [],
          images: [
            {
              hasAltData: false,
              alternative: '',
              title: '',
              fileName: 'a.jpg',
              matchers: ['a.jpg'],
              isDecorative: true,
            },
          ],
        },
      },
    };

    it('adds the decorative rule as an own check for HTML CodeSniffer, which has no custom rules', async () => {
      const result = await new ScanRunner().run(decorativeSettings, 'htmlcs');

      expect(result.violations.map((v) => v.id)).toContain('a11y-img-decorative-ignored');
    });

    it('leaves the decorative rule to axe, which carries it itself', async () => {
      const result = await new ScanRunner().run(decorativeSettings, 'axe');

      expect(result.violations.map((v) => v.id)).not.toContain('a11y-img-decorative-ignored');
    });

    it.each<ScanEngine>(['axe', 'htmlcs'])(
      'lists the decorative images of the page for the %s engine',
      async (engine) => {
        const result = await new ScanRunner().run(decorativeSettings, engine);

        expect(result.decorativeImages).toEqual([expect.objectContaining({ contentElementUid: 5, fileName: 'a.jpg' })]);
      },
    );

    it('skips the built-in image texts rules for the decorative image', async () => {
      const result = await new ScanRunner().run(decorativeSettings, 'htmlcs');

      expect(result.violations.map((v) => v.id)).toEqual([
        'image-alt',
        'a11y-img-alt-filename',
        'a11y-img-decorative-ignored',
      ]);
    });
  });

  describe('with extension points', () => {
    const providerIssue = {
      ...engineViolation,
      id: 'provider-rule',
      impact: 'serious',
      helpUrl: 'https://example.com/help',
    };
    let fetchMock: jest.Mock;

    beforeEach(() => {
      fetchMock = jest.fn();
      (global as unknown as Record<string, unknown>).fetch = fetchMock;
    });

    function respond(map: Record<string, unknown[] | number>): void {
      fetchMock.mockImplementation(async (url: string) => {
        const body = map[url];
        if (typeof body === 'number') {
          return { ok: false, status: body, json: async () => ({}) };
        }
        return { ok: true, status: 200, json: async () => body };
      });
    }

    it('appends provider issues to the violations and reports failed providers', async () => {
      respond({ '/ok': [providerIssue], '/broken': 500 });

      const result = await new ScanRunner().run(
        { ...settings, issueProviders: { ok: '/ok', broken: '/broken' } },
        'axe',
      );

      expect(result.violations.map((v) => v.id)).toContain('provider-rule');
      expect(result.failedProviders).toEqual(['broken']);
    });

    it('sets an empty failedProviders list without providers', async () => {
      const result = await new ScanRunner().run(settings, 'axe');

      expect(result.failedProviders).toEqual([]);
    });

    it('drops own rules replaced by a delivering provider and keeps those of a failed one', async () => {
      // The provider reports the image, so its finding replaces the own one.
      const imageIssue = {
        ...providerIssue,
        nodes: [
          {
            html: '<img src="b.jpg" alt="IMG_1234">',
            target: [],
            contentElementUid: 5,
            dataAvailable: false,
            imageCheck: { fileName: 'b.jpg' },
          },
        ],
      };
      respond({ '/ok': [imageIssue], '/broken': 500 });

      const result = await new ScanRunner().run(
        {
          ...settings,
          // The provider checks the stored data, so only a finding on a content element's image it reports is dropped.
          contentFacts: {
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
          },
          issueProviders: { ok: '/ok', broken: '/broken' },
          replacedRules: { 'a11y-img-alt-filename': 'ok', 'a11y-img-alt-too-short': 'broken' },
        },
        'axe',
      );

      expect(result.violations.map((v) => v.id)).toEqual([
        'image-alt',
        'a11y-redundant-img-title',
        'a11y-img-alt-too-short',
        'provider-rule',
      ]);
    });
  });
});

describe('ScanRunner on a page with the preview badge of the core', () => {
  afterEach(() => {
    jest.restoreAllMocks();
    document.querySelectorAll('iframe').forEach((f) => f.remove());
  });

  // The core adds the badge to every workspace preview, and to a live preview of a hidden or restricted page.
  it.each<ScanEngine>(['axe', 'htmlcs'])('scans the page without the badge for the %s engine', async (engine) => {
    (window as unknown as Record<string, unknown>).TYPO3 = { lang: {} };
    mockIframeLoad(
      '<html><body><main><h1>Page</h1></main><div id="typo3-preview-info">Preview of workspace Draft</div></body></html>',
    );
    const badgeSeen: boolean[] = [];
    const engineImplementation = (iframe: HTMLIFrameElement): { run: jest.Mock } => ({
      run: jest.fn(async () => {
        badgeSeen.push(iframe.contentDocument?.getElementById('typo3-preview-info') !== null);
        return { violations: [], incomplete: [], passes: [], url: '' };
      }),
    });
    jest.mocked(AxeEngine).mockImplementation((iframe) => engineImplementation(iframe) as unknown as AxeEngine);
    jest.mocked(HtmlCsEngine).mockImplementation((iframe) => engineImplementation(iframe) as unknown as HtmlCsEngine);

    await new ScanRunner().run(settings, engine);

    expect(badgeSeen).toEqual([false]);
  });
});
