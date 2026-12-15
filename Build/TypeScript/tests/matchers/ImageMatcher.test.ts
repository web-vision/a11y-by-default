import type { ContentFactsIndex } from '../../src/ContentFacts';
import { matchImageSource } from '../../src/matchers/ImageMatcher';

function makeIndex(images: ContentFactsIndex['images']): ContentFactsIndex {
  return { headings: [], links: [], images, tables: [], contentElementUids: new Set(), storedMarkup: new Map() };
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

describe('matchImageSource file name matching', () => {
  const entry = {
    hasAltData: false,
    alternative: '',
    title: '',
    fileName: 'a.jpg',
    matchers: ['a.jpg', 'csm_a_0123456789.jpg'],
    isDecorative: true,
    contentElementUid: 1,
  };

  it('does not match a file whose name only ends with the matcher', () => {
    expect(matchImageSource('/fileadmin/data.jpg', makeIndex([entry]))).toBeUndefined();
    expect(matchImageSource('/fileadmin/logo-bg.jpg', makeIndex([{ ...entry, matchers: ['bg.jpg'] }]))).toBeUndefined();
  });

  it('does not match a file whose name only starts with the matcher', () => {
    expect(matchImageSource('/fileadmin/a.jpg.bak', makeIndex([entry]))).toBeUndefined();
  });

  it('does not match a directory that carries the matcher name', () => {
    expect(matchImageSource('/fileadmin/a.jpg/other.png', makeIndex([entry]))).toBeUndefined();
  });

  it('matches the original file and ignores query and fragment', () => {
    expect(matchImageSource('https://example.com/fileadmin/a.jpg?v=3#top', makeIndex([entry]))).toMatchObject({
      contentElementUid: 1,
    });
  });

  it('matches a processed file by its complete name', () => {
    expect(matchImageSource('/fileadmin/_processed_/1/2/csm_a_0123456789.jpg', makeIndex([entry]))).toMatchObject({
      contentElementUid: 1,
    });
  });

  it('does not match a processed file of another image with the same ending', () => {
    expect(matchImageSource('/fileadmin/_processed_/1/2/csm_data_0123456789.jpg', makeIndex([entry]))).toBeUndefined();
  });

  it('matches an encoded file name', () => {
    const index = makeIndex([{ ...entry, matchers: ['my photo.jpg'] }]);

    expect(matchImageSource('/fileadmin/my%20photo.jpg', index)).toMatchObject({ contentElementUid: 1 });
  });

  it('returns undefined when the source ends with a slash', () => {
    expect(matchImageSource('/fileadmin/', makeIndex([entry]))).toBeUndefined();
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
