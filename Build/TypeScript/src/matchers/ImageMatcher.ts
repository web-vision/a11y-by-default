import type { ContentFactsIndex } from '../ContentFacts';

export interface ImageMatch {
  contentElementUid: number;
  hasAltData: boolean;
  alternative: string;
  title: string;
  fileName: string;
  /** True only when every reference that matches the image is marked as decorative. */
  isDecorative: boolean;
  /**
   * The same file is referenced several times with different flags. The file name cannot tell the rendered
   * image apart, so the flag is not applied and a finding on it goes to the developer.
   */
  decorativeConflict: boolean;
}

/**
 * The file name a src or href points to: the last path segment without query and fragment, URL-decoded.
 *
 * The matchers of an image are complete file names, the original and every processed file
 * (`csm_<basename>_<hash>.<ext>`, `preview_<basename>_<hash>.<ext>`), so only the whole last segment may match.
 * A substring would let `a.jpg` match `data.jpg` and `bg.jpg` match `logo-bg.jpg`.
 */
function extractFileName(srcOrHref: string): string {
  const path = srcOrHref.split('#')[0].split('?')[0];
  const segment = path.substring(path.lastIndexOf('/') + 1);
  try {
    return decodeURIComponent(segment);
  } catch {
    return segment;
  }
}

export function matchImageSource(srcOrHref: string, index: ContentFactsIndex): ImageMatch | undefined {
  const value = srcOrHref.trim();
  if (value === '') {
    return undefined;
  }

  const fileName = extractFileName(value);
  if (fileName === '') {
    return undefined;
  }

  const matches = index.images.filter((image) =>
    image.matchers.some((matcher) => matcher !== '' && matcher === fileName),
  );
  const match = matches[0];
  if (match === undefined) {
    return undefined;
  }

  const decorativeCount = matches.filter((image) => image.isDecorative).length;

  return {
    contentElementUid: match.contentElementUid,
    hasAltData: match.hasAltData,
    alternative: match.alternative,
    title: match.title,
    fileName: match.fileName,
    isDecorative: decorativeCount === matches.length,
    decorativeConflict: decorativeCount > 0 && decorativeCount < matches.length,
  };
}
