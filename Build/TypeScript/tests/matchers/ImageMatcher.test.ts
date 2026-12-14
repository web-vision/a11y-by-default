import type { ContentFactsIndex } from '../../src/ContentFacts';
import { matchImageSource } from '../../src/matchers/ImageMatcher';

function makeIndex(images: ContentFactsIndex['images']): ContentFactsIndex {
  return { headings: [], links: [], images, tables: [] };
}

describe('matchImageSource', () => {
  it('matches when the rendered src contains a known processed-file matcher', () => {
    const index = makeIndex([
      {
        hasAltData: false,
        alternative: '',
        title: '',
        fileName: '',
        matchers: ['csm_max-kukurudziak_e169eb3b6d.webp'],
        isDecorative: false,
        contentElementUid: 38,
      },
    ]);
    const src = '/fileadmin/_processed_/0/2/csm_max-kukurudziak_e169eb3b6d.webp';
    expect(matchImageSource(src, index)).toEqual({
      contentElementUid: 38,
      hasAltData: false,
      alternative: '',
      title: '',
      fileName: '',
      isDecorative: false,
      decorativeConflict: false,
    });
  });

  it('reports hasAltData true when the matched image has alt data in the database', () => {
    const index = makeIndex([
      {
        hasAltData: true,
        alternative: '',
        title: '',
        fileName: '',
        matchers: ['photo.webp'],
        isDecorative: false,
        contentElementUid: 38,
      },
    ]);
    expect(matchImageSource('/fileadmin/photo.webp', index)).toEqual({
      contentElementUid: 38,
      hasAltData: true,
      alternative: '',
      title: '',
      fileName: '',
      isDecorative: false,
      decorativeConflict: false,
    });
  });

  it('passes the stored alternative, title and file name through', () => {
    const index = makeIndex([
      {
        hasAltData: true,
        alternative: 'A cat',
        title: 'A cat',
        fileName: 'cat.webp',
        matchers: ['photo.webp'],
        isDecorative: false,
        contentElementUid: 38,
      },
    ]);
    expect(matchImageSource('/fileadmin/photo.webp', index)).toEqual({
      contentElementUid: 38,
      hasAltData: true,
      alternative: 'A cat',
      title: 'A cat',
      fileName: 'cat.webp',
      isDecorative: false,
      decorativeConflict: false,
    });
  });

  it('returns undefined when no matcher is contained in the source', () => {
    const index = makeIndex([
      {
        hasAltData: false,
        alternative: '',
        title: '',
        fileName: '',
        matchers: ['photo.webp'],
        isDecorative: false,
        contentElementUid: 38,
      },
    ]);
    expect(matchImageSource('/typo3conf/ext/theme/Icons/logo.svg', index)).toBeUndefined();
  });

  it('returns undefined for a blank source', () => {
    const index = makeIndex([
      {
        hasAltData: false,
        alternative: '',
        title: '',
        fileName: '',
        matchers: ['photo.webp'],
        isDecorative: false,
        contentElementUid: 38,
      },
    ]);
    expect(matchImageSource('  ', index)).toBeUndefined();
  });
});

describe('matchImageSource decorative flag', () => {
  const entry = {
    hasAltData: false,
    alternative: '',
    title: '',
    fileName: 'a.jpg',
    matchers: ['a.jpg'],
    contentElementUid: 1,
  };

  it('takes the flag of the matching reference', () => {
    const index = makeIndex([{ ...entry, isDecorative: true }]);

    expect(matchImageSource('/a.jpg', index)).toMatchObject({ isDecorative: true, decorativeConflict: false });
  });

  it('reports a conflict instead of a flag when the references of a file differ', () => {
    const index = makeIndex([
      { ...entry, isDecorative: true },
      { ...entry, isDecorative: false, contentElementUid: 2 },
    ]);

    expect(matchImageSource('/a.jpg', index)).toMatchObject({ isDecorative: false, decorativeConflict: true });
  });
});
