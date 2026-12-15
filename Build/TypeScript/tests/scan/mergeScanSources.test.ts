import { ImageRulesCheck } from '../../src/checks/ImageRulesCheck';
import type { ContentFactsIndex } from '../../src/ContentFacts';
import { mergeScanSources } from '../../src/scan/mergeScanSources';
import type { AccessibilityIssue, EngineResult, IssueNode } from '../../src/types';

function makeIssue(id: string, nodes: IssueNode[] = []): AccessibilityIssue {
  return { id, impact: 'serious', description: 'd', help: 'h', helpUrl: '', tags: [], nodes };
}

function storedDefectNode(target: string, fileName = 'a.jpg'): IssueNode {
  return { html: '<img>', target: [target], contentElementUid: 7, dataAvailable: false, fileName };
}

function templateDefectNode(target: string): IssueNode {
  return { html: '<img>', target: [target], contentElementUid: 7, dataAvailable: true, fileName: 'a.jpg' };
}

// The shape AccessibilityIssueMapper gives a finding of the image data checks.
function imageCheckIssue(
  contentElementUid: number,
  fileName: string,
  check = 'suspicious-alt-text',
): AccessibilityIssue {
  const node = {
    html: `<img src="${fileName}" alt="">`,
    target: [],
    contentElementUid,
    dataAvailable: false,
    record: { table: 'tt_content', uid: contentElementUid },
    imageCheck: { fileName, message: 'Alt text is not meaningful.' },
  };
  return { ...makeIssue(`image-check/${check}`, [node]), tags: ['image-check'] };
}

function incompleteMarker(): AccessibilityIssue {
  return { ...makeIssue('image-check/incomplete'), impact: 'moderate', tags: ['image-check'] };
}

function unmatchedNode(target: string): IssueNode {
  return { html: '<img>', target: [target] };
}

function engineResult(): EngineResult {
  return {
    violations: [makeIssue('image-alt'), makeIssue('label')],
    incomplete: [makeIssue('color-contrast'), makeIssue('image-alt')],
    passes: [makeIssue('image-alt'), makeIssue('document-title')],
    url: 'https://example.test/',
  };
}

describe('mergeScanSources', () => {
  it('puts the own image issues behind the engine violations and the provider issues last', () => {
    const result = mergeScanSources(
      engineResult(),
      [makeIssue('a11y-img-alt-filename')],
      { issues: [makeIssue('vendor-rule')], failed: [] },
      {},
    );

    expect(result.violations.map((i) => i.id)).toEqual(['image-alt', 'label', 'a11y-img-alt-filename', 'vendor-rule']);
    expect(result.incomplete.map((i) => i.id)).toEqual(['color-contrast', 'image-alt']);
    expect(result.url).toBe('https://example.test/');
  });

  it('drops an own issue of a replaced rule whose image the provider reports with a stored defect', () => {
    const result = mergeScanSources(
      engineResult(),
      [
        makeIssue('a11y-img-alt-filename', [storedDefectNode('#a')]),
        makeIssue('a11y-img-alt-too-short', [storedDefectNode('#b')]),
      ],
      { issues: [imageCheckIssue(7, 'a.jpg')], failed: [] },
      { 'a11y-img-alt-filename': 'vendor' },
    );

    expect(result.violations.map((i) => i.id)).toEqual([
      'image-alt',
      'label',
      'a11y-img-alt-too-short',
      'image-check/suspicious-alt-text',
    ]);
  });

  it('drops an own issue when the provider reports the image for another check than the replaced rule', () => {
    const result = mergeScanSources(
      engineResult(),
      [makeIssue('a11y-img-alt-filename', [storedDefectNode('#a')])],
      { issues: [imageCheckIssue(7, 'a.jpg', 'redundant-alt-title')], failed: [] },
      { 'a11y-img-alt-filename': 'vendor' },
    );

    expect(result.violations.map((i) => i.id)).toEqual(['image-alt', 'label', 'image-check/redundant-alt-title']);
  });

  it('keeps an own issue with a stored defect when the provider reports nothing for the image', () => {
    const result = mergeScanSources(
      engineResult(),
      [makeIssue('a11y-img-alt-filename', [storedDefectNode('#a')])],
      { issues: [], failed: [] },
      { 'a11y-img-alt-filename': 'vendor' },
    );

    expect(result.violations.map((i) => i.id)).toEqual(['image-alt', 'label', 'a11y-img-alt-filename']);
    expect(result.violations[2].nodes).toEqual([storedDefectNode('#a')]);
  });

  it('keeps an own issue when the provider reports another file of the same content element', () => {
    const result = mergeScanSources(
      engineResult(),
      [makeIssue('a11y-img-alt-filename', [storedDefectNode('#a', 'a.jpg')])],
      { issues: [imageCheckIssue(7, 'b.jpg')], failed: [] },
      { 'a11y-img-alt-filename': 'vendor' },
    );

    expect(result.violations.map((i) => i.id)).toEqual([
      'image-alt',
      'label',
      'a11y-img-alt-filename',
      'image-check/suspicious-alt-text',
    ]);
  });

  it('keeps an own issue when the provider reports the same file in another content element', () => {
    const result = mergeScanSources(
      engineResult(),
      [makeIssue('a11y-img-alt-filename', [storedDefectNode('#a')])],
      { issues: [imageCheckIssue(8, 'a.jpg')], failed: [] },
      { 'a11y-img-alt-filename': 'vendor' },
    );

    expect(result.violations.map((i) => i.id)).toContain('a11y-img-alt-filename');
  });

  it('keeps an own issue when the incomplete provider report leaves the image out', () => {
    const result = mergeScanSources(
      engineResult(),
      [makeIssue('a11y-img-alt-filename', [storedDefectNode('#a')])],
      { issues: [incompleteMarker()], failed: [] },
      { 'a11y-img-alt-filename': 'vendor' },
    );

    expect(result.violations.map((i) => i.id)).toEqual([
      'image-alt',
      'label',
      'a11y-img-alt-filename',
      'image-check/incomplete',
    ]);
  });

  it('keeps an own issue when only a provider node without file name names the content element', () => {
    const result = mergeScanSources(
      engineResult(),
      [makeIssue('a11y-img-alt-filename', [storedDefectNode('#a')])],
      { issues: [makeIssue('vendor-rule', [{ html: '<p>', target: [], contentElementUid: 7 }])], failed: [] },
      { 'a11y-img-alt-filename': 'vendor' },
    );

    expect(result.violations.map((i) => i.id)).toContain('a11y-img-alt-filename');
  });

  it('keeps an own issue of a replaced rule on an image without a content element', () => {
    const result = mergeScanSources(
      engineResult(),
      [makeIssue('a11y-img-alt-redundant-prefix', [unmatchedNode('#page-image')])],
      { issues: [], failed: [] },
      { 'a11y-img-alt-redundant-prefix': 'vendor' },
    );

    expect(result.violations.map((i) => i.id)).toEqual(['image-alt', 'label', 'a11y-img-alt-redundant-prefix']);
    expect(result.violations[2].nodes).toEqual([unmatchedNode('#page-image')]);
  });

  it('keeps an own issue of a replaced rule whose stored data is fine but whose output is not', () => {
    const result = mergeScanSources(
      engineResult(),
      [makeIssue('a11y-redundant-img-title', [templateDefectNode('#template')])],
      { issues: [], failed: [] },
      { 'a11y-redundant-img-title': 'vendor' },
    );

    expect(result.violations.map((i) => i.id)).toEqual(['image-alt', 'label', 'a11y-redundant-img-title']);
    expect(result.violations[2].nodes).toEqual([templateDefectNode('#template')]);
  });

  it('keeps an own issue of a replaced rule on a content element without a data verdict', () => {
    const node: IssueNode = { html: '<img>', target: ['#no-verdict'], contentElementUid: 7 };
    const result = mergeScanSources(
      engineResult(),
      [makeIssue('a11y-img-alt-filename', [node])],
      { issues: [], failed: [] },
      { 'a11y-img-alt-filename': 'vendor' },
    );

    expect(result.violations.map((i) => i.id)).toEqual(['image-alt', 'label', 'a11y-img-alt-filename']);
  });

  it('keeps only the nodes of a replaced rule the provider does not report', () => {
    const ownIssue = makeIssue('a11y-img-alt-filename', [
      storedDefectNode('#stored'),
      unmatchedNode('#unmatched'),
      templateDefectNode('#template'),
    ]);
    const result = mergeScanSources(
      engineResult(),
      [ownIssue],
      { issues: [imageCheckIssue(7, 'a.jpg', 'redundant-alt-title')], failed: [] },
      {
        'a11y-img-alt-filename': 'vendor',
      },
    );

    expect(result.violations[2].nodes).toEqual([unmatchedNode('#unmatched'), templateDefectNode('#template')]);
    expect(ownIssue.nodes).toHaveLength(3);
  });

  it('keeps the nodes with stored defects when the replacing provider failed', () => {
    const result = mergeScanSources(
      engineResult(),
      [makeIssue('a11y-img-alt-filename', [storedDefectNode('#stored')])],
      { issues: [imageCheckIssue(7, 'a.jpg')], failed: ['vendor'] },
      { 'a11y-img-alt-filename': 'vendor' },
    );

    expect(result.violations.map((i) => i.id)).toEqual([
      'image-alt',
      'label',
      'a11y-img-alt-filename',
      'image-check/suspicious-alt-text',
    ]);
    expect(result.violations[2].nodes).toEqual([storedDefectNode('#stored')]);
  });

  it('keeps an own rule whose replacing provider failed', () => {
    const result = mergeScanSources(
      engineResult(),
      [makeIssue('a11y-img-alt-filename'), makeIssue('a11y-img-alt-too-short')],
      { issues: [], failed: ['broken'] },
      { 'a11y-img-alt-filename': 'vendor', 'a11y-img-alt-too-short': 'broken' },
    );

    expect(result.violations.map((i) => i.id)).toEqual(['image-alt', 'label', 'a11y-img-alt-too-short']);
  });

  it('keeps engine findings and provider issues that share a replaced rule id', () => {
    const result = mergeScanSources(
      engineResult(),
      [],
      { issues: [makeIssue('image-alt'), makeIssue('a11y-img-alt-filename')], failed: [] },
      { 'image-alt': 'vendor', 'a11y-img-alt-filename': 'vendor' },
    );

    expect(result.violations.map((i) => i.id)).toEqual(['image-alt', 'label', 'image-alt', 'a11y-img-alt-filename']);
    expect(result.incomplete.map((i) => i.id)).toEqual(['color-contrast', 'image-alt']);
    expect(result.passes.map((i) => i.id)).toEqual(['image-alt', 'document-title']);
  });

  it.each(['image-alt', 'a11y-img-alt-empty-not-decorative'])(
    'drops a %s node of the engine whose image the image data reports without alt text',
    (ruleId) => {
      const engine = {
        ...engineResult(),
        violations: [makeIssue(ruleId, [storedDefectNode('#a'), storedDefectNode('#b', 'b.jpg')])],
      };

      const result = mergeScanSources(
        engine,
        [],
        { issues: [imageCheckIssue(7, 'a.jpg', 'missing-alt-text')], failed: [] },
        {},
      );

      expect(result.violations.map((i) => i.id)).toEqual([ruleId, 'image-check/missing-alt-text']);
      expect(result.violations[0].nodes).toEqual([storedDefectNode('#b', 'b.jpg')]);
    },
  );

  it('drops an engine finding of a missing alt text completely when the image data reports all its images', () => {
    const engine = {
      ...engineResult(),
      violations: [makeIssue('image-alt', [storedDefectNode('#a')]), makeIssue('label')],
    };

    const result = mergeScanSources(
      engine,
      [],
      { issues: [imageCheckIssue(7, 'a.jpg', 'missing-alt-text')], failed: [] },
      {},
    );

    expect(result.violations.map((i) => i.id)).toEqual(['label', 'image-check/missing-alt-text']);
  });

  it('drops an own a11y-img-alt-empty-not-decorative node, as HTML CodeSniffer reports it, whose image the image data reports', () => {
    const own = [makeIssue('a11y-img-alt-empty-not-decorative', [storedDefectNode('#a')])];

    const result = mergeScanSources(
      engineResult(),
      own,
      { issues: [imageCheckIssue(7, 'a.jpg', 'missing-alt-text')], failed: [] },
      {},
    );

    expect(result.violations.map((i) => i.id)).toEqual(['image-alt', 'label', 'image-check/missing-alt-text']);
  });

  it('keeps an engine finding of a missing alt text whose stored data is fine but whose output is not', () => {
    const engine = { ...engineResult(), violations: [makeIssue('image-alt', [templateDefectNode('#a')])] };

    const result = mergeScanSources(
      engine,
      [],
      { issues: [imageCheckIssue(7, 'a.jpg', 'missing-alt-text')], failed: [] },
      {},
    );

    expect(result.violations.map((i) => i.id)).toEqual(['image-alt', 'image-check/missing-alt-text']);
  });

  it('keeps an engine finding of a missing alt text when the image data does not report the image', () => {
    const engine = {
      ...engineResult(),
      violations: [makeIssue('image-alt', [storedDefectNode('#a'), unmatchedNode('#c')])],
    };

    const result = mergeScanSources(engine, [], { issues: [], failed: ['image-check'] }, {});

    expect(result.violations[0].nodes).toEqual([storedDefectNode('#a'), unmatchedNode('#c')]);
  });

  it('keeps engine findings of other rules on an image the image data reports', () => {
    const engine = { ...engineResult(), violations: [makeIssue('image-redundant-alt', [storedDefectNode('#a')])] };

    const result = mergeScanSources(
      engine,
      [],
      { issues: [imageCheckIssue(7, 'a.jpg', 'missing-alt-text')], failed: [] },
      {},
    );

    expect(result.violations.map((i) => i.id)).toEqual(['image-redundant-alt', 'image-check/missing-alt-text']);
  });

  it('passes the failed providers on', () => {
    const result = mergeScanSources(engineResult(), [], { issues: [], failed: ['vendor'] }, {});

    expect(result.failedProviders).toEqual(['vendor']);
  });
});

// Texts the page rules find in the stored data while the image data checks do not: the provider reports nothing for
// these images, so the own findings have to stay.
describe('mergeScanSources with the own image rules', () => {
  const index = (alternative: string): ContentFactsIndex => ({
    headings: [],
    links: [],
    tables: [],
    images: [
      {
        hasAltData: true,
        alternative,
        title: '',
        fileName: 'a.jpg',
        matchers: ['a.jpg'],
        isDecorative: false,
        contentElementUid: 7,
      },
    ],
    contentElementUids: new Set([7]),
    storedMarkup: new Map(),
  });
  const ownIssues = (alternative: string): AccessibilityIssue[] =>
    new ImageRulesCheck((key) => key).run(
      new DOMParser().parseFromString(`<html><body><img src="/a.jpg" alt="${alternative}"></body></html>`, 'text/html'),
      index(alternative),
    );
  const replaced = {
    'a11y-redundant-img-title': 'image-check',
    'a11y-img-alt-too-short': 'image-check',
    'a11y-img-alt-redundant-prefix': 'image-check',
    'a11y-img-alt-filename': 'image-check',
  };
  const texts = [
    'IMG 4711 am Strand',
    'DSC_0042 Sonnenuntergang',
    'Bildschirmfoto 2024-05-12 um 10.15.32',
    'Ein Bild',
    'Das Foto',
    'An image',
    'The picture',
    'Image',
    'Photo',
    'Picture',
    'Grafik',
    'Photo von der Alm',
    'Foto of the hut',
    'Foto  von der Alm',
  ];

  it.each(texts)('keeps the own finding on "%s" when the provider does not report the image', (alternative) => {
    const own = ownIssues(alternative);
    expect(own.length).toBeGreaterThan(0);
    expect(own.every((issue) => issue.nodes[0].dataAvailable === false)).toBe(true);

    const result = mergeScanSources(engineResult(), own, { issues: [], failed: [] }, replaced);

    expect(result.violations.slice(2)).toEqual(own);
  });

  it.each(texts)('drops the own finding on "%s" when the provider reports the image', (alternative) => {
    const result = mergeScanSources(
      engineResult(),
      ownIssues(alternative),
      { issues: [imageCheckIssue(7, 'a.jpg')], failed: [] },
      replaced,
    );

    expect(result.violations.map((i) => i.id)).toEqual(['image-alt', 'label', 'image-check/suspicious-alt-text']);
  });

  it.each(texts)('keeps the own finding on "%s" when the provider failed', (alternative) => {
    const own = ownIssues(alternative);

    const result = mergeScanSources(engineResult(), own, { issues: [], failed: ['image-check'] }, replaced);

    expect(result.violations.slice(2)).toEqual(own);
  });

  it.each(texts)('keeps the own finding on "%s" when the incomplete report leaves the image out', (alternative) => {
    const own = ownIssues(alternative);

    const result = mergeScanSources(engineResult(), own, { issues: [incompleteMarker()], failed: [] }, replaced);

    expect(result.violations.slice(2, -1)).toEqual(own);
  });
});
