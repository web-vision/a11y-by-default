import { normalizeText, type ContentFactsIndex } from '../ContentFacts';
import { matchImageSource, type ImageMatch } from './ImageMatcher';

function matchTextAgainstKnownContent(text: string, index: ContentFactsIndex): number | undefined {
  const normalized = normalizeText(text);
  if (normalized === '') {
    return undefined;
  }

  const headingMatch = index.headings.find((heading) => normalizeText(heading.text) === normalized);
  if (headingMatch !== undefined) {
    return headingMatch.contentElementUid;
  }

  const linkMatch = index.links.find((link) => normalizeText(link.text) === normalized);
  return linkMatch?.contentElementUid;
}

function parseUrl(value: string, base: string): URL | undefined {
  try {
    return new URL(value, base);
  } catch {
    return undefined;
  }
}

/**
 * Returns scheme, host, path, query and fragment of an href, resolved against the given base, or undefined for an
 * href whose rendered URL cannot be known here (t3:// references and legacy page ids are resolved by the frontend).
 * A trailing slash is dropped, as TYPO3 routes a page with and without it.
 */
function normalizeHref(href: string, base: string): string | undefined {
  // A typolink parameter (header_link) appends target, class and title to the URL, separated by whitespace.
  const value = href.trim().split(/\s+/)[0] ?? '';
  if (value === '' || value.startsWith('t3:') || /^\d+$/.test(value)) {
    return undefined;
  }

  const url = parseUrl(value, base);
  if (url === undefined) {
    return undefined;
  }
  const path = url.pathname.length > 1 ? url.pathname.replace(/\/+$/, '') : url.pathname;
  return `${url.protocol}//${url.host}${path}${url.search}${url.hash}`;
}

function matchHrefAgainstKnownLinks(anchor: Element, index: ContentFactsIndex): number | undefined {
  const base = anchor.baseURI;
  const rendered = normalizeHref(anchor.getAttribute('href') ?? '', base);
  if (rendered === undefined) {
    return undefined;
  }

  // A stored relative path is rendered relative to the site root; only a bare fragment or query stays on the page.
  const siteRoot = parseUrl('/', base)?.href ?? base;
  const match = index.links.find(
    (link) => normalizeHref(link.href, /^\s*[#?]/.test(link.href) ? base : siteRoot) === rendered,
  );
  return match?.contentElementUid;
}

export type LinkMatch = Omit<ImageMatch, 'isDecorative' | 'decorativeConflict'>;

export function matchLink(anchor: Element, index: ContentFactsIndex): LinkMatch | undefined {
  const text = anchor.textContent ?? '';
  const ariaLabel = anchor.getAttribute('aria-label') ?? '';

  const textMatch = matchTextAgainstKnownContent(text, index) ?? matchTextAgainstKnownContent(ariaLabel, index);
  if (textMatch !== undefined) {
    return { contentElementUid: textMatch, hasAltData: false, alternative: '', title: '', fileName: '' };
  }

  const hrefMatch = matchHrefAgainstKnownLinks(anchor, index);
  if (hrefMatch !== undefined) {
    return { contentElementUid: hrefMatch, hasAltData: false, alternative: '', title: '', fileName: '' };
  }

  const image = anchor.querySelector('img');
  return image !== null ? matchImageSource(image.getAttribute('src') ?? '', index) : undefined;
}
