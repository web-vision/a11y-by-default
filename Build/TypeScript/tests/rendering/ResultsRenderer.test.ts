import { FilterController } from '../../src/filtering/FilterController';
import { ResultsRenderer } from '../../src/rendering/ResultsRenderer';
import { ViolationClassifier } from '../../src/ViolationClassifier';
import type { AccessibilityIssue, ScanResult } from '../../src/types';

const EMPTY_RESULT: ScanResult = { violations: [], incomplete: [], passes: [], url: '', failedProviders: [] };

function makeIssue(overrides: Partial<AccessibilityIssue> = {}): AccessibilityIssue {
  return {
    id: 'image-alt',
    impact: 'serious',
    help: 'Images must have alternate text',
    helpUrl: 'https://dequeuniversity.com/rules/axe/4.6/image-alt',
    description: 'Ensures img elements have alternate text',
    tags: ['wcag2a'],
    nodes: [{ html: '<img src="photo.jpg">', target: ['#main img'] }],
    ...overrides,
  };
}

function mockTYPO3Lang(): void {
  (window as unknown as Record<string, unknown>).TYPO3 = {
    lang: {
      'module.results.violations': 'Violations',
      'module.results.incomplete': 'Needs review',
      'module.results.empty': 'No accessibility issues found.',
      'module.results.providerFailed': 'Additional checks could not be loaded: %s',
    },
  };
}

function makeRenderer(): ResultsRenderer {
  return new ResultsRenderer(new ViolationClassifier({}), new FilterController());
}

describe('ResultsRenderer', () => {
  let container: HTMLElement;

  beforeEach(() => {
    mockTYPO3Lang();
    container = document.createElement('div');
    document.body.appendChild(container);
  });

  afterEach(() => {
    container.remove();
  });

  it('renders a success callout when there are no violations', () => {
    makeRenderer().render(container, EMPTY_RESULT);
    expect(container.querySelector('.callout-success')).not.toBeNull();
  });

  it('omits the success callout when violations are present', () => {
    const result: ScanResult = { ...EMPTY_RESULT, violations: [makeIssue()] };
    makeRenderer().render(container, result);
    expect(container.querySelector('.callout-success')).toBeNull();
  });

  it('omits the success callout when there are no violations but items need review', () => {
    const result: ScanResult = { ...EMPTY_RESULT, incomplete: [makeIssue()] };
    makeRenderer().render(container, result);
    expect(container.querySelector('.callout-success')).toBeNull();
  });

  it('always renders both violation and incomplete sections', () => {
    makeRenderer().render(container, EMPTY_RESULT);
    const sections = container.querySelectorAll('section');
    expect(sections.length).toBe(2);
  });

  it('always renders the needs-review info callout, even without incomplete issues', () => {
    makeRenderer().render(container, EMPTY_RESULT);
    expect(container.querySelector('.callout-info')).not.toBeNull();
  });

  it('lists failed providers in an info callout', () => {
    const result: ScanResult = { ...EMPTY_RESULT, failedProviders: ['first', 'second'] };
    makeRenderer().render(container, result);
    const callouts = Array.from(container.querySelectorAll('.callout-info')).map((el) => el.textContent);
    expect(callouts).toContain('Additional checks could not be loaded: first, second');
    expect(container.querySelector('.callout-success')).toBeNull();
  });

  it('escapes provider identifiers in the failed provider callout', () => {
    const result: ScanResult = { ...EMPTY_RESULT, failedProviders: ['<img src=x onerror=alert(1)>'] };
    makeRenderer().render(container, result);
    expect(container.querySelector('img')).toBeNull();
    expect(container.innerHTML).toContain('&lt;img src=x onerror=alert(1)&gt;');
  });

  it('renders no failed provider callout when every provider loaded', () => {
    makeRenderer().render(container, EMPTY_RESULT);
    expect(container.textContent).not.toContain('Additional checks could not be loaded');
  });

  it('renders the needs-review info callout under its section heading', () => {
    makeRenderer().render(container, EMPTY_RESULT);
    const section = container.querySelector('section[aria-labelledby="a11y-incomplete-heading"]');
    expect(section?.querySelector('.callout-info')).not.toBeNull();
  });

  it('renders a divider between the violations and needs-review sections', () => {
    makeRenderer().render(container, EMPTY_RESULT);
    expect(container.querySelector('hr')).not.toBeNull();
  });
});

describe('ResultsRenderer decorative images', () => {
  let container: HTMLElement;

  beforeEach(() => {
    mockTYPO3Lang();
    container = document.createElement('div');
    document.body.appendChild(container);
  });

  afterEach(() => {
    container.remove();
  });

  const decorativeImages = [{ contentElementUid: 7, fileName: 'divider.png', src: 'https://example.com/divider.png' }];

  it('lists the images marked as decorative in a group of their own, with a thumbnail named after the file', () => {
    makeRenderer().render(container, { ...EMPTY_RESULT, decorativeImages });

    const section = container.querySelector('[aria-labelledby="a11y-decorative-heading"]');
    expect(section?.querySelector('h2#a11y-decorative-heading')).not.toBeNull();
    expect(section?.querySelectorAll('ul > li')).toHaveLength(1);
    expect(section?.querySelector('img')?.getAttribute('alt')).toBe('divider.png');
    expect(section?.querySelector('img')?.getAttribute('src')).toBe('https://example.com/divider.png');
  });

  it('keeps the success state of a page without findings', () => {
    makeRenderer().render(container, { ...EMPTY_RESULT, decorativeImages });

    expect(container.querySelector('.callout-success')).not.toBeNull();
  });

  it('adds no finding card and no severity counter', () => {
    makeRenderer().render(container, { ...EMPTY_RESULT, decorativeImages });

    expect(container.querySelectorAll('[data-impact]')).toHaveLength(0);
  });

  it('renders no group without decorative images', () => {
    makeRenderer().render(container, EMPTY_RESULT);

    expect(container.querySelector('[data-a11y-decorative-images]')).toBeNull();
  });

  it('leaves out the thumbnail of a source that is not http(s)', () => {
    makeRenderer().render(container, {
      ...EMPTY_RESULT,
      decorativeImages: [{ contentElementUid: 7, fileName: 'x.png', src: 'javascript:alert(1)' }],
    });

    expect(container.querySelector('[data-a11y-decorative-images] img')).toBeNull();
  });
});
