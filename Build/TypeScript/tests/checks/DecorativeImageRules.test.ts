import { readFileSync } from 'fs';
import { join } from 'path';
import {
  ALT_EMPTY_NOT_DECORATIVE_RULE_ID,
  buildAxeDecorativeConfiguration,
  collectDecorativeImages,
  DECORATIVE_IGNORED_RULE_ID,
  DecorativeImageCheck,
  evaluateImageElement,
} from '../../src/checks/DecorativeImageRules';
import type { ContentFactsIndex } from '../../src/ContentFacts';
import { resolveContentMatch } from '../../src/matchers';
import { matchImageSource } from '../../src/matchers/ImageMatcher';
import { ViolationClassifier } from '../../src/ViolationClassifier';
import type { ClassificationRule } from '../../src/types';

const resolveLabel = (key: string): string => `label:${key}`;

type ImageEntry = ContentFactsIndex['images'][number];

function makeFact(overrides: Partial<ImageEntry> = {}): ImageEntry {
  return {
    hasAltData: false,
    alternative: '',
    title: '',
    fileName: 'a.jpg',
    matchers: ['a.jpg'],
    isDecorative: false,
    contentElementUid: 7,
    ...overrides,
  };
}

function makeIndex(...images: ImageEntry[]): ContentFactsIndex {
  return { headings: [], links: [], images, tables: [], contentElementUids: new Set(), storedMarkup: new Map() };
}

function makeDocument(body: string): Document {
  return new DOMParser().parseFromString(`<html><body>${body}</body></html>`, 'text/html');
}

function verdictFor(imgHtml: string, index: ContentFactsIndex): ReturnType<typeof evaluateImageElement> {
  return evaluateImageElement(makeDocument(imgHtml).querySelector('img')!, index);
}

// The decision table of the plan: flag x rendered alt x stored alt text.
const TABLE: Array<{
  name: string;
  fact: Partial<ImageEntry>;
  img: string;
  expected: { ruleId: string; dataAvailable: boolean } | null;
}> = [
  { name: 'flagged, alt=""', fact: { isDecorative: true }, img: '<img src="/a.jpg" alt="">', expected: null },
  {
    name: 'flagged, role=presentation without alt',
    fact: { isDecorative: true },
    img: '<img src="/a.jpg" role="presentation">',
    expected: null,
  },
  {
    name: 'flagged, role=none with text',
    fact: { isDecorative: true },
    img: '<img src="/a.jpg" role="none" alt="Cat">',
    expected: null,
  },
  {
    name: 'flagged, alt with text',
    fact: { isDecorative: true },
    img: '<img src="/a.jpg" alt="Cat">',
    expected: { ruleId: DECORATIVE_IGNORED_RULE_ID, dataAvailable: true },
  },
  {
    name: 'flagged, no alt attribute',
    fact: { isDecorative: true },
    img: '<img src="/a.jpg">',
    expected: { ruleId: DECORATIVE_IGNORED_RULE_ID, dataAvailable: true },
  },
  {
    name: 'not flagged, alt="", stored alt empty',
    fact: {},
    img: '<img src="/a.jpg" alt="">',
    expected: { ruleId: ALT_EMPTY_NOT_DECORATIVE_RULE_ID, dataAvailable: false },
  },
  {
    name: 'not flagged, alt="", stored alt filled',
    fact: { hasAltData: true, alternative: 'A cat' },
    img: '<img src="/a.jpg" alt="">',
    expected: { ruleId: ALT_EMPTY_NOT_DECORATIVE_RULE_ID, dataAvailable: true },
  },
  { name: 'not flagged, no alt attribute', fact: {}, img: '<img src="/a.jpg">', expected: null },
  { name: 'not flagged, alt with text', fact: {}, img: '<img src="/a.jpg" alt="A cat">', expected: null },
  {
    name: 'image without a matching reference',
    fact: { matchers: ['other.jpg'] },
    img: '<img src="/a.jpg" alt="">',
    expected: null,
  },
];

describe('evaluateDecorativeImage', () => {
  it.each(TABLE)('$name', ({ fact, img, expected }) => {
    expect(verdictFor(img, makeIndex(makeFact(fact)))).toEqual(expected);
  });

  it('sends an empty alt on a file referenced with different flags to the developer', () => {
    const index = makeIndex(makeFact({ isDecorative: true }), makeFact({ isDecorative: false, contentElementUid: 8 }));

    expect(verdictFor('<img src="/a.jpg" alt="">', index)).toEqual({
      ruleId: ALT_EMPTY_NOT_DECORATIVE_RULE_ID,
      dataAvailable: true,
    });
  });

  it('does not apply the flag to a file referenced with different flags when a text is rendered', () => {
    const index = makeIndex(makeFact({ isDecorative: true }), makeFact({ isDecorative: false, contentElementUid: 8 }));

    expect(verdictFor('<img src="/a.jpg" alt="A cat">', index)).toBeNull();
  });

  it('applies the flag when every reference of the file is marked', () => {
    const index = makeIndex(makeFact({ isDecorative: true }), makeFact({ isDecorative: true, contentElementUid: 8 }));

    expect(matchImageSource('/a.jpg', index)?.isDecorative).toBe(true);
    expect(verdictFor('<img src="/a.jpg" alt="A cat">', index)?.ruleId).toBe(DECORATIVE_IGNORED_RULE_ID);
  });
});

describe('DecorativeImageCheck (HTML CodeSniffer path)', () => {
  it.each(TABLE)('$name', ({ fact, img, expected }) => {
    const issues = new DecorativeImageCheck(resolveLabel).run(makeDocument(img), makeIndex(makeFact(fact)));

    expect(issues.map((issue) => issue.id)).toEqual(expected === null ? [] : [expected.ruleId]);
    expect(issues[0]?.nodes[0]?.dataAvailable).toBe(expected?.dataAvailable);
    expect(issues[0]?.nodes[0]?.contentElementUid).toBe(expected === null ? undefined : 7);
  });

  it('names the file of the image, so a finding of the image data checks can stand in for it', () => {
    const [issue] = new DecorativeImageCheck(resolveLabel).run(
      makeDocument('<img src="/a.jpg" alt="">'),
      makeIndex(makeFact({ isDecorative: false })),
    );

    expect(issue?.nodes[0]?.fileName).toBe('a.jpg');
  });

  it('reports serious issues with the labels of the rule', () => {
    const [issue] = new DecorativeImageCheck(resolveLabel).run(
      makeDocument('<img src="/a.jpg" alt="Cat">'),
      makeIndex(makeFact({ isDecorative: true })),
    );

    expect(issue).toMatchObject({
      id: DECORATIVE_IGNORED_RULE_ID,
      impact: 'serious',
      help: `label:rule.${DECORATIVE_IGNORED_RULE_ID}.help`,
      description: `label:rule.${DECORATIVE_IGNORED_RULE_ID}.description`,
    });
  });
});

describe('resolveContentMatch for the decorative rules (axe path)', () => {
  it('names the file of the image, so a finding of the image data checks can stand in for it', () => {
    const img = makeDocument('<img src="/a.jpg" alt="">').querySelector('img');

    const match = resolveContentMatch(ALT_EMPTY_NOT_DECORATIVE_RULE_ID, img, makeIndex(makeFact()));

    expect(match).toEqual({ contentElementUid: 7, dataAvailable: false, fileName: 'a.jpg' });
  });
});

describe('classification of the decorative rules', () => {
  const rules: Record<string, ClassificationRule> = {
    [DECORATIVE_IGNORED_RULE_ID]: { responsibility: 'developer', hint: 'developer' },
    [ALT_EMPTY_NOT_DECORATIVE_RULE_ID]: { responsibility: 'editor', hint: 'editor', developerHint: 'developer' },
  };
  const run = (imgHtml: string, fact: Partial<ImageEntry>): string[] => {
    const issues = new DecorativeImageCheck(resolveLabel).run(makeDocument(imgHtml), makeIndex(makeFact(fact)));
    return issues.map((issue) => new ViolationClassifier(rules).classify(issue).responsibility);
  };

  it('sends a template that ignores the flag to the developer', () => {
    expect(run('<img src="/a.jpg" alt="Cat">', { isDecorative: true })).toEqual(['developer']);
  });

  it('sends a missing alt text to the editor', () => {
    expect(run('<img src="/a.jpg" alt="">', {})).toEqual(['editor']);
  });

  it('sends a discarded stored alt text to the developer', () => {
    expect(run('<img src="/a.jpg" alt="">', { hasAltData: true })).toEqual(['developer']);
  });
});

describe('buildAxeDecorativeConfiguration', () => {
  it('registers one check and one rule per decorative rule', () => {
    const configuration = buildAxeDecorativeConfiguration(makeIndex(), resolveLabel);

    expect(configuration.rules.map((rule) => rule.id)).toEqual([
      DECORATIVE_IGNORED_RULE_ID,
      ALT_EMPTY_NOT_DECORATIVE_RULE_ID,
    ]);
    expect(configuration.rules.every((rule) => rule.selector === 'img')).toBe(true);
    expect(configuration.checks.map((check) => check.id)).toEqual(configuration.rules.flatMap((rule) => rule.any));
  });

  it.each(TABLE)('checks of the axe rules agree with the table: $name', ({ fact, img, expected }) => {
    const configuration = buildAxeDecorativeConfiguration(makeIndex(makeFact(fact)), resolveLabel);
    const element = makeDocument(img).querySelector('img')!;

    const failedRules = configuration.rules
      .filter((rule) => !configuration.checks.find((check) => check.id === rule.any[0])!.evaluate(element))
      .map((rule) => rule.id);

    expect(failedRules).toEqual(expected === null ? [] : [expected.ruleId]);
  });
});

describe('with the real axe-core', () => {
  // axe-core runs in jsdom without layout, which is enough for rules about attributes.
  const axeSource = readFileSync(join(__dirname, '../../../../Resources/Public/JavaScript/Vendor/axe.min.js'), 'utf8');
  type RealAxe = {
    configure(spec: unknown): void;
    run(
      context: Document,
      options: unknown,
    ): Promise<{ violations: Array<{ id: string; impact: string; nodes: unknown[] }> }>;
    reset(): void;
  };

  function loadAxe(): RealAxe {
    const holder = window as unknown as { axe?: RealAxe; eval(code: string): void };
    holder.eval(axeSource);
    return holder.axe!;
  }

  async function violationIds(img: string, fact: Partial<ImageEntry>): Promise<string[]> {
    const axe = loadAxe();
    axe.configure(buildAxeDecorativeConfiguration(makeIndex(makeFact(fact)), resolveLabel));
    document.body.innerHTML = `<main>${img}</main>`;
    const results = await axe.run(document, {
      runOnly: [DECORATIVE_IGNORED_RULE_ID, ALT_EMPTY_NOT_DECORATIVE_RULE_ID],
    });
    axe.reset();
    return results.violations.map((violation) => violation.id);
  }

  afterEach(() => {
    document.body.innerHTML = '';
  });

  it.each(TABLE)('reports as the table says: $name', async ({ fact, img, expected }) => {
    expect(await violationIds(img, fact)).toEqual(expected === null ? [] : [expected.ruleId]);
  });
});

describe('collectDecorativeImages', () => {
  it('lists each flagged image file once, with its content element', () => {
    const document = makeDocument('<img src="/a.jpg" alt=""><img src="/a.jpg" alt=""><img src="/b.jpg" alt="">');
    const index = makeIndex(
      makeFact({ isDecorative: true, fileName: 'a.jpg' }),
      makeFact({ matchers: ['b.jpg'], fileName: 'b.jpg' }),
    );

    expect(collectDecorativeImages(document, index)).toEqual([
      expect.objectContaining({ contentElementUid: 7, fileName: 'a.jpg' }),
    ]);
  });

  it('lists nothing without a flagged image', () => {
    expect(collectDecorativeImages(makeDocument('<img src="/a.jpg" alt="">'), makeIndex(makeFact()))).toEqual([]);
  });
});
