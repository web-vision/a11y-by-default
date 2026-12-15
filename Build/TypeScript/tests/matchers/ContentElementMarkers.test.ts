import type { ContentFactsIndex } from '../../src/ContentFacts';
import { resolveContentMatch } from '../../src/matchers';
import { findMarkedContentElementUid } from '../../src/matchers/ContentElementMarkers';
import { ViolationClassifier } from '../../src/ViolationClassifier';

// The stored texts of the content elements of PAGE: the editor entered the empty headings.
const STORED_MARKUP = new Map([
  [10, ['<h2></h2><p>Text</p>']],
  [11, ['<h3></h3>']],
]);

function makeIndex(contentElementUids: number[], overrides: Partial<ContentFactsIndex> = {}): ContentFactsIndex {
  return {
    headings: [],
    links: [],
    images: [],
    tables: [],
    contentElementUids: new Set(contentElementUids),
    storedMarkup: STORED_MARKUP,
    ...overrides,
  };
}

function renderPage(body: string): Document {
  const page = document.implementation.createHTMLDocument('Scanned page');
  page.body.innerHTML = body;
  return page;
}

function elementOf(page: Document, selector: string): Element {
  const element = page.querySelector(selector);
  if (element === null) {
    throw new Error(`No element for ${selector}`);
  }
  return element;
}

const PAGE = `
  <header><h2 id="template-heading"></h2></header>
  <!--a11y-ce:10-->
  <div><h2 id="in-ten"></h2><p id="text-in-ten">Text</p></div>
  <!--a11y-ce:11--><section><h3 id="in-eleven"></h3></section><!--/a11y-ce:11-->
  <p id="after-eleven">After the nested element</p>
  <!--a11y-ce:99--><p id="in-other-page">Referenced from another page</p><!--/a11y-ce:99-->
  <!--/a11y-ce:10-->
  <footer><p id="footer">Footer</p></footer>
`;

describe('findMarkedContentElementUid', () => {
  it('returns the content element the node is rendered in', () => {
    const page = renderPage(PAGE);
    expect(findMarkedContentElementUid(elementOf(page, '#in-ten'))).toBe(10);
  });

  it('returns the innermost content element of nested ones', () => {
    const page = renderPage(PAGE);
    expect(findMarkedContentElementUid(elementOf(page, '#in-eleven'))).toBe(11);
  });

  it('returns the outer content element again after a nested one is closed', () => {
    const page = renderPage(PAGE);
    expect(findMarkedContentElementUid(elementOf(page, '#after-eleven'))).toBe(10);
  });

  it('returns nothing for the markup of the template around the content elements', () => {
    const page = renderPage(PAGE);
    expect(findMarkedContentElementUid(elementOf(page, '#template-heading'))).toBeUndefined();
    expect(findMarkedContentElementUid(elementOf(page, '#footer'))).toBeUndefined();
  });

  it('ignores other comments', () => {
    const page = renderPage('<!-- a11y-ce:5 --><!--a11y-ce:abc--><p id="node">Text</p>');
    expect(findMarkedContentElementUid(elementOf(page, '#node'))).toBeUndefined();
  });

  it('returns nothing on a page without markers', () => {
    const page = renderPage('<p id="node">Text</p>');
    expect(findMarkedContentElementUid(elementOf(page, '#node'))).toBeUndefined();
  });
});

describe('resolveContentMatch with content element markers', () => {
  it('assigns a node of the stored text to the marked content element of the page', () => {
    const page = renderPage(PAGE);
    expect(resolveContentMatch('empty-heading', elementOf(page, '#in-ten'), makeIndex([10, 11]))).toEqual({
      contentElementUid: 10,
    });
  });

  it('assigns a node of a nested content element to the innermost one', () => {
    const page = renderPage(PAGE);
    expect(resolveContentMatch('empty-heading', elementOf(page, '#in-eleven'), makeIndex([10, 11]))).toEqual({
      contentElementUid: 11,
    });
  });

  it('assigns nothing when the innermost content element is not one of the page', () => {
    const page = renderPage(PAGE);
    expect(resolveContentMatch('empty-heading', elementOf(page, '#in-other-page'), makeIndex([10, 11]))).toEqual({});
  });

  it('assigns nothing to a node the template renders between the markers', () => {
    const page = renderPage(
      '<!--a11y-ce:10--><div class="card"><h2 id="card-heading"></h2><img id="icon" src="/_assets/icon.svg"><a id="more" href="/news/1"><i></i></a><p>Text</p></div><!--/a11y-ce:10-->',
    );
    const index = makeIndex([10]);
    expect(
      resolveContentMatch(
        'empty-heading',
        elementOf(page, '#card-heading'),
        makeIndex([10], { storedMarkup: new Map([[10, ['<p>Text</p>']]]) }),
      ),
    ).toEqual({});
    expect(resolveContentMatch('image-alt', elementOf(page, '#icon'), index)).toEqual({});
    expect(resolveContentMatch('link-name', elementOf(page, '#more'), index)).toEqual({});
  });

  it('assigns an image of the stored text the rule matcher does not know to the marked content element', () => {
    const page = renderPage('<!--a11y-ce:10--><p><img id="inline" src="/fileadmin/inline.jpg"></p><!--/a11y-ce:10-->');
    const index = makeIndex([10], { storedMarkup: new Map([[10, ['<p><img src="fileadmin/inline.jpg"></p>']]]) });
    expect(resolveContentMatch('image-alt', elementOf(page, '#inline'), index)).toEqual({ contentElementUid: 10 });
  });

  it('assigns nothing to a node of a content element without stored text', () => {
    const page = renderPage(PAGE);
    expect(
      resolveContentMatch(
        'empty-heading',
        elementOf(page, '#in-ten'),
        makeIndex([10, 11], { storedMarkup: new Map() }),
      ),
    ).toEqual({});
  });

  it('assigns nothing outside the markers', () => {
    const page = renderPage(PAGE);
    expect(resolveContentMatch('empty-heading', elementOf(page, '#template-heading'), makeIndex([10, 11]))).toEqual({});
  });

  it('keeps the match of the rule matcher over the markers', () => {
    const page = renderPage('<!--a11y-ce:10--><h2 id="heading">Known heading</h2><!--/a11y-ce:10-->');
    const index = makeIndex([10, 20], { headings: [{ text: 'Known heading', contentElementUid: 20 }] });
    expect(resolveContentMatch('heading-order', elementOf(page, '#heading'), index)).toEqual({ contentElementUid: 20 });
  });

  it('leaves the responsibility to the rule: an empty heading is the editor’s, a contrast the developer’s', () => {
    const page = renderPage(PAGE);
    const index = makeIndex([10, 11]);
    const classifier = new ViolationClassifier({
      'empty-heading': { responsibility: 'editor', hint: 'Give the heading a text.' },
      'color-contrast': { responsibility: 'developer', hint: 'Adjust the colours.' },
    });
    const issue = (id: string, selector: string) => ({
      id,
      impact: 'minor' as const,
      help: '',
      helpUrl: '',
      description: '',
      tags: [],
      nodes: [{ html: '', target: [selector], ...resolveContentMatch(id, elementOf(page, selector), index) }],
    });

    expect(classifier.classify(issue('empty-heading', '#in-ten'))).toMatchObject({
      responsibility: 'editor',
      contentElementUid: 10,
    });
    expect(classifier.classify(issue('color-contrast', '#text-in-ten')).responsibility).toBe('developer');
  });
});

describe('resolveContentMatch for a content element of raw HTML', () => {
  it('flags a node the markers assign to a raw HTML element', () => {
    const page = renderPage(PAGE);
    const index = makeIndex([10, 11], { rawMarkupUids: new Set([10]) });
    expect(resolveContentMatch('color-contrast', elementOf(page, '#text-in-ten'), index)).toEqual({
      contentElementUid: 10,
      rawMarkup: true,
    });
  });

  it('flags a node a rule matcher assigns to a raw HTML element', () => {
    const page = renderPage('<h2 id="heading">Known heading</h2>');
    const index = makeIndex([20], {
      headings: [{ text: 'Known heading', contentElementUid: 20 }],
      rawMarkupUids: new Set([20]),
    });
    expect(resolveContentMatch('heading-order', elementOf(page, '#heading'), index)).toEqual({
      contentElementUid: 20,
      rawMarkup: true,
    });
  });

  it('does not flag a node of another content element', () => {
    const page = renderPage(PAGE);
    const index = makeIndex([10, 11], { rawMarkupUids: new Set([10]) });
    expect(resolveContentMatch('empty-heading', elementOf(page, '#in-eleven'), index)).toEqual({
      contentElementUid: 11,
    });
  });
});
