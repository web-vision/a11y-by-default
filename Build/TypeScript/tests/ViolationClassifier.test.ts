import { ViolationClassifier } from '../src/ViolationClassifier';
import type { AccessibilityIssue } from '../src/types';

function makeIssue(overrides: Partial<AccessibilityIssue> = {}): AccessibilityIssue {
  return {
    id: 'heading-order',
    impact: 'moderate',
    help: 'Heading levels should only increase by one',
    helpUrl: 'https://dequeuniversity.com/rules/axe/4.12/heading-order',
    description: 'Ensure the order of headings is semantically correct',
    tags: [],
    nodes: [{ html: '<h3>Heeeheeeeeheee</h3>', target: ['h3'] }],
    ...overrides,
  };
}

describe('ViolationClassifier', () => {
  afterEach(() => {
    delete (window as unknown as Record<string, unknown>).TYPO3;
  });

  it('classifies an unknown rule as unknown', () => {
    const classifier = new ViolationClassifier({});
    const classification = classifier.classify(makeIssue({ id: 'unlisted-rule' }));
    expect(classification.responsibility).toBe('unknown');
  });

  it('uses the translated fallback hint for an unknown rule', () => {
    (window as unknown as Record<string, unknown>).TYPO3 = {
      lang: { 'hint.unclassified': 'Translated fallback hint' },
    };
    const classifier = new ViolationClassifier({});
    expect(classifier.classify(makeIssue({ id: 'unlisted-rule' })).hint).toBe('Translated fallback hint');
  });

  it('keeps a static developer rule as developer regardless of node resolution', () => {
    const classifier = new ViolationClassifier({
      'color-contrast': { responsibility: 'developer', hint: 'Adjust CSS colors.' },
    });
    const issue = makeIssue({
      id: 'color-contrast',
      nodes: [{ html: '<p>text</p>', target: ['p'], contentElementUid: 5 }],
    });
    expect(classifier.classify(issue)).toEqual({ responsibility: 'developer', hint: 'Adjust CSS colors.' });
  });

  it('keeps editor responsibility for a node-less finding of an editor rule', () => {
    const classifier = new ViolationClassifier({
      'image-check/incomplete': { responsibility: 'editor', hint: 'Check the images.' },
    });
    const issue = makeIssue({ id: 'image-check/incomplete', nodes: [] });
    expect(classifier.classify(issue)).toEqual({ responsibility: 'editor', hint: 'Check the images.' });
  });

  it('keeps developer responsibility for a node-less finding of a developer rule', () => {
    const classifier = new ViolationClassifier({
      'color-contrast': { responsibility: 'developer', hint: 'Adjust CSS colors.' },
    });
    const issue = makeIssue({ id: 'color-contrast', nodes: [] });
    expect(classifier.classify(issue)).toEqual({ responsibility: 'developer', hint: 'Adjust CSS colors.' });
  });

  it('classifies an editor rule as editor when a node resolves to a content element', () => {
    const classifier = new ViolationClassifier({
      'heading-order': {
        responsibility: 'editor',
        hint: 'Change the Header Layout.',
        developerHint: 'Fix the template.',
      },
    });
    const issue = makeIssue({ nodes: [{ html: '<h3>Heeeheeeeeheee</h3>', target: ['h3'], contentElementUid: 52 }] });
    expect(classifier.classify(issue)).toEqual({
      responsibility: 'editor',
      hint: 'Change the Header Layout.',
      contentElementUid: 52,
    });
  });

  it('passes the record of the matched node on for an editor rule', () => {
    const classifier = new ViolationClassifier({ 'link-name': { responsibility: 'editor', hint: 'Add link text.' } });
    const issue = makeIssue({
      id: 'link-name',
      nodes: [
        {
          html: '<a href="/"></a>',
          target: ['a'],
          contentElementUid: 3,
          record: { table: 'tx_test_item', uid: 7 },
        },
      ],
    });
    expect(classifier.classify(issue)).toEqual({
      responsibility: 'editor',
      hint: 'Add link text.',
      contentElementUid: 3,
      record: { table: 'tx_test_item', uid: 7 },
    });
  });

  it('keeps a page-level editor rule with the editor although no node resolves to a content element', () => {
    const classifier = new ViolationClassifier({
      'page-has-heading-one': { responsibility: 'editor', hint: 'Give one heading the level H1.', pageLevel: true },
    });
    const issue = makeIssue({
      id: 'page-has-heading-one',
      nodes: [{ html: '<html lang="en">', target: ['html'] }],
    });
    expect(classifier.classify(issue)).toEqual({ responsibility: 'editor', hint: 'Give one heading the level H1.' });
  });

  it('keeps a page-level developer rule with the developer', () => {
    const classifier = new ViolationClassifier({
      'landmark-one-main': { responsibility: 'developer', hint: 'Add a main landmark.', pageLevel: true },
    });
    const issue = makeIssue({ id: 'landmark-one-main', nodes: [{ html: '<html lang="en">', target: ['html'] }] });
    expect(classifier.classify(issue)).toEqual({ responsibility: 'developer', hint: 'Add a main landmark.' });
  });

  it('downgrades an editor rule to developer using developerHint when no node resolves', () => {
    const classifier = new ViolationClassifier({
      'link-name': { responsibility: 'editor', hint: 'Add link text.', developerHint: 'Fix the template link.' },
    });
    const issue = makeIssue({ id: 'link-name', nodes: [{ html: '<a href="/"></a>', target: ['.header__logo'] }] });
    expect(classifier.classify(issue)).toEqual({ responsibility: 'developer', hint: 'Fix the template link.' });
  });

  it('falls back to the editor hint when downgrading and no developerHint is defined', () => {
    const classifier = new ViolationClassifier({
      'link-name': { responsibility: 'editor', hint: 'Add link text.' },
    });
    const issue = makeIssue({ id: 'link-name', nodes: [{ html: '<a href="/"></a>', target: ['.header__logo'] }] });
    expect(classifier.classify(issue)).toEqual({ responsibility: 'developer', hint: 'Add link text.' });
  });

  it('downgrades to developer when the matched data already exists but is not rendered', () => {
    const classifier = new ViolationClassifier({
      'image-alt': { responsibility: 'editor', hint: 'Add alt text.', developerHint: 'Fix the template rendering.' },
    });
    const issue = makeIssue({
      id: 'image-alt',
      nodes: [{ html: '<img src="photo.webp">', target: ['img'], contentElementUid: 38, dataAvailable: true }],
    });
    expect(classifier.classify(issue)).toEqual({ responsibility: 'developer', hint: 'Fix the template rendering.' });
  });

  it('uses the first resolved node when nodes are a mix of resolved and unresolved', () => {
    const classifier = new ViolationClassifier({
      'heading-order': { responsibility: 'editor', hint: 'Change the Header Layout.' },
    });
    const issue = makeIssue({
      nodes: [
        { html: '<h1>Site Title</h1>', target: ['h1'] },
        { html: '<h3>Heeeheeeeeheee</h3>', target: ['h3'], contentElementUid: 52 },
      ],
    });
    expect(classifier.classify(issue)).toEqual({
      responsibility: 'editor',
      hint: 'Change the Header Layout.',
      contentElementUid: 52,
    });
  });
});

describe('ViolationClassifier for raw HTML', () => {
  beforeEach(() => {
    (window as unknown as Record<string, unknown>).TYPO3 = {
      lang: { 'hint.raw-html': 'The markup comes from a raw HTML element.' },
    };
  });

  afterEach(() => {
    delete (window as unknown as Record<string, unknown>).TYPO3;
  });

  const rawNode = { html: '<p>Text</p>', target: ['p'], contentElementUid: 7, rawMarkup: true };

  it.each(['color-contrast', 'unlisted-rule', 'empty-heading'])(
    'gives a finding of %s in a raw HTML element to the editor',
    (ruleId) => {
      const classifier = new ViolationClassifier({
        'color-contrast': { responsibility: 'developer', hint: 'Adjust CSS colors.' },
        'empty-heading': { responsibility: 'editor', hint: 'Give the heading a text.', developerHint: 'Template.' },
      });

      expect(classifier.classify(makeIssue({ id: ruleId, nodes: [rawNode] }))).toEqual({
        responsibility: 'editor',
        hint: 'The markup comes from a raw HTML element.',
        contentElementUid: 7,
      });
    },
  );

  it('keeps a page level rule with the rule', () => {
    const classifier = new ViolationClassifier({
      'page-has-heading-one': { responsibility: 'editor', hint: 'Add a main heading.', pageLevel: true },
    });

    expect(classifier.classify(makeIssue({ id: 'page-has-heading-one', nodes: [rawNode] })).hint).toBe(
      'Add a main heading.',
    );
  });
});
