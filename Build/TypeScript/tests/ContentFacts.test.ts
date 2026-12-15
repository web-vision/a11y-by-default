import { buildContentFactsIndex, normalizeText } from '../src/ContentFacts';
import type { ContentFacts } from '../src/types';

describe('normalizeText', () => {
  it('trims, collapses whitespace, and lower-cases', () => {
    expect(normalizeText('  Heeeheeeeeheee  \n')).toBe('heeeheeeeeheee');
    expect(normalizeText('Multi   word\ttext')).toBe('multi word text');
  });
});

describe('buildContentFactsIndex', () => {
  const facts: ContentFacts = {
    51: { headings: [{ text: 'Tset', level: 1 }], links: [], images: [], tables: [] },
    52: {
      headings: [{ text: 'Heeeheeeeeheee', level: 3 }],
      links: [{ text: 'Read more', href: '/camino' }],
      images: [
        { hasAltData: false, alternative: '', title: '', fileName: '', matchers: ['photo.webp'], isDecorative: false },
      ],
      tables: [{ cellTexts: ['Name', 'Age'] }],
    },
  };

  it('flattens headings with their owning content element uid', () => {
    const index = buildContentFactsIndex(facts);
    expect(index.headings).toEqual([
      { text: 'Tset', contentElementUid: 51 },
      { text: 'Heeeheeeeeheee', contentElementUid: 52 },
    ]);
  });

  it('flattens links, images, and tables with their owning content element uid', () => {
    const index = buildContentFactsIndex(facts);
    expect(index.links).toEqual([{ text: 'Read more', href: '/camino', contentElementUid: 52 }]);
    expect(index.images).toEqual([
      {
        hasAltData: false,
        alternative: '',
        title: '',
        fileName: '',
        matchers: ['photo.webp'],
        isDecorative: false,
        contentElementUid: 52,
      },
    ]);
    expect(index.tables).toEqual([{ cellTexts: ['Name', 'Age'], contentElementUid: 52 }]);
  });

  it('returns empty arrays for an empty facts object', () => {
    const index = buildContentFactsIndex({});
    expect(index).toEqual({
      headings: [],
      links: [],
      images: [],
      tables: [],
      contentElementUids: new Set(),
      storedMarkup: new Map(),
      rawMarkupUids: new Set(),
    });
  });

  it('keeps the stored texts of each content element', () => {
    const index = buildContentFactsIndex({
      51: { headings: [], links: [], images: [], tables: [] },
      52: { headings: [], links: [], images: [], tables: [], markup: ['A header', '<p>Text</p>'] },
    });
    expect(index.storedMarkup).toEqual(new Map([[52, ['A header', '<p>Text</p>']]]));
  });

  it('knows every content element of the page, also one without facts', () => {
    const index = buildContentFactsIndex({
      51: { headings: [{ text: 'Tset', level: 1 }], links: [], images: [], tables: [] },
      52: { headings: [], links: [], images: [], tables: [] },
    });
    expect(index.contentElementUids).toEqual(new Set([51, 52]));
  });
});

describe('buildContentFactsIndex with raw markup', () => {
  it('collects the content elements whose markup the editor writes as raw HTML', () => {
    const index = buildContentFactsIndex({
      61: { headings: [], links: [], images: [], tables: [], rawMarkup: true },
      62: { headings: [], links: [], images: [], tables: [], rawMarkup: false },
      63: { headings: [], links: [], images: [], tables: [] },
    });
    expect([...(index.rawMarkupUids ?? [])]).toEqual([61]);
  });
});
