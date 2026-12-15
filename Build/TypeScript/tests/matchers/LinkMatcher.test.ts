import type { ContentFactsIndex } from '../../src/ContentFacts';
import { matchLink } from '../../src/matchers/LinkMatcher';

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

function anchor(html: string): HTMLAnchorElement {
  const el = document.createElement('a');
  el.innerHTML = html;
  return el;
}

describe('matchLink', () => {
  it('matches by the anchor own visible text against known heading text', () => {
    const el = anchor('Tset');
    const index = makeIndex({ headings: [{ text: 'Tset', contentElementUid: 51 }] });
    expect(matchLink(el, index)).toEqual({
      contentElementUid: 51,
      hasAltData: false,
      alternative: '',
      title: '',
      fileName: '',
    });
  });

  it('matches by aria-label against known link text', () => {
    const el = anchor('');
    el.setAttribute('aria-label', 'Read more');
    const index = makeIndex({ links: [{ text: 'Read more', href: '/camino', contentElementUid: 52 }] });
    expect(matchLink(el, index)).toEqual({
      contentElementUid: 52,
      hasAltData: false,
      alternative: '',
      title: '',
      fileName: '',
    });
  });

  it('matches by href against a known link', () => {
    const el = anchor('');
    el.setAttribute('href', '/camino');
    const index = makeIndex({ links: [{ text: 'Read more', href: '/camino', contentElementUid: 52 }] });
    expect(matchLink(el, index)).toEqual({
      contentElementUid: 52,
      hasAltData: false,
      alternative: '',
      title: '',
      fileName: '',
    });
  });

  it('delegates to image matching when the anchor wraps an img', () => {
    const el = anchor('<img src="/fileadmin/photo.webp">');
    const index = makeIndex({
      images: [
        {
          hasAltData: true,
          alternative: '',
          title: '',
          fileName: '',
          matchers: ['photo.webp'],
          isDecorative: false,
          contentElementUid: 38,
        },
      ],
    });
    expect(matchLink(el, index)).toEqual({
      contentElementUid: 38,
      hasAltData: true,
      alternative: '',
      title: '',
      fileName: '',
      isDecorative: false,
      decorativeConflict: false,
    });
  });

  it('does not attribute a template logo link to a content element whose link merely contains its href', () => {
    const el = anchor('<svg aria-hidden="true"></svg>');
    el.setAttribute('href', '/en/');
    el.className = 'header__logo';
    const index = makeIndex({
      links: [
        {
          text: 'DeepL Translate for TYPO3: Development update 04/2024',
          href: 'https://www.web-vision.de/en/deepl-translate-for-typo3-development-update-04-2024.html#c8459',
          contentElementUid: 271,
        },
      ],
    });
    expect(matchLink(el, index)).toBeUndefined();
  });

  it('does not attribute a root link to a content element linking a page by t3:// reference', () => {
    const el = anchor('');
    el.setAttribute('href', '/');
    const index = makeIndex({ links: [{ text: 'About us', href: 't3://page?uid=5', contentElementUid: 60 }] });
    expect(matchLink(el, index)).toBeUndefined();
  });

  it('does not match a link whose path only starts with the stored href', () => {
    const el = anchor('');
    el.setAttribute('href', 'https://example.com/camino-trail');
    const index = makeIndex({ links: [{ text: 'Camino', href: 'https://example.com/camino', contentElementUid: 53 }] });
    expect(matchLink(el, index)).toBeUndefined();
  });

  it.each([
    ['a root-relative href against a stored absolute URL', '/camino', 'http://localhost/camino'],
    ['an absolute href against a stored root-relative path', 'http://localhost/camino', '/camino'],
    ['a trailing slash on the rendered href', 'https://example.com/camino/', 'https://example.com/camino'],
    ['a trailing slash on the stored href', 'https://example.com/camino', 'https://example.com/camino/'],
    ['a header link with typolink target and class', 'https://example.com/camino', 'https://example.com/camino _blank'],
    ['the same fragment on both sides', 'https://example.com/news.html#c8459', 'https://example.com/news.html#c8459'],
    ['a stored path relative to the site root', '/fileadmin/report.pdf', 'fileadmin/report.pdf'],
    ['a different host case', 'https://Example.com/camino', 'https://example.com/camino'],
  ])('matches %s', (_label, renderedHref, storedHref) => {
    const el = anchor('');
    el.setAttribute('href', renderedHref);
    const index = makeIndex({ links: [{ text: 'Camino', href: storedHref, contentElementUid: 53 }] });
    expect(matchLink(el, index)?.contentElementUid).toBe(53);
  });

  it.each([
    ['a different fragment', 'https://example.com/news.html#c1', 'https://example.com/news.html#c2'],
    ['a different query', 'https://example.com/list?page=2', 'https://example.com/list?page=1'],
    ['a different host', 'https://other.example/camino', 'https://example.com/camino'],
    ['a legacy numeric page reference', '/5', '5'],
  ])('does not match %s', (_label, renderedHref, storedHref) => {
    const el = anchor('');
    el.setAttribute('href', renderedHref);
    const index = makeIndex({ links: [{ text: 'Camino', href: storedHref, contentElementUid: 53 }] });
    expect(matchLink(el, index)).toBeUndefined();
  });

  it('returns undefined when nothing correlates (e.g. a template-rendered logo link)', () => {
    const el = anchor('');
    el.setAttribute('href', '/');
    el.className = 'header__logo';
    const index = makeIndex();
    expect(matchLink(el, index)).toBeUndefined();
  });
});
