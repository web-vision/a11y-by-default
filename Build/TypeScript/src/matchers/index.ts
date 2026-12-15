import { evaluateImageElement, isDecorativeImageRule } from '../checks/DecorativeImageRules';
import type { ContentFactsIndex } from '../ContentFacts';
import { matchHeadingText } from './HeadingMatcher';
import { matchImageSource } from './ImageMatcher';
import { matchLink } from './LinkMatcher';
import { matchTable } from './TableMatcher';

export interface ContentMatchResult {
  contentElementUid?: number;
  dataAvailable?: boolean;
  /** The stored file name of the content element image the node shows. */
  fileName?: string;
}

const HEADING_RULES = new Set(['heading-order']);
const IMAGE_RULES = new Set(['image-alt', 'input-image-alt', 'area-alt']);
const LINK_RULES = new Set(['link-name']);
const TABLE_RULES = new Set(['td-headers-attr', 'th-has-data-cells']);

function resolveHeadingMatch(element: Element, index: ContentFactsIndex): ContentMatchResult {
  const uid = matchHeadingText(element.textContent ?? '', index);
  return uid !== undefined ? { contentElementUid: uid } : {};
}

function resolveImageMatch(ruleId: string, element: Element, index: ContentFactsIndex): ContentMatchResult {
  const attribute = ruleId === 'area-alt' ? 'href' : 'src';
  const match = matchImageSource(element.getAttribute(attribute) ?? '', index);
  if (match === undefined) {
    return {};
  }

  // A decorative image has no alt text to maintain, so an engine finding on it is not the editor's.
  return {
    contentElementUid: match.contentElementUid,
    dataAvailable: match.hasAltData || match.isDecorative,
    fileName: match.fileName,
  };
}

function resolveDecorativeImageMatch(element: Element, index: ContentFactsIndex): ContentMatchResult {
  const match = matchImageSource(element.getAttribute('src') ?? '', index);
  const verdict = evaluateImageElement(element, index);
  return match !== undefined && verdict !== null
    ? { contentElementUid: match.contentElementUid, dataAvailable: verdict.dataAvailable, fileName: match.fileName }
    : {};
}

function resolveLinkMatch(element: Element, index: ContentFactsIndex): ContentMatchResult {
  const match = matchLink(element, index);
  return match !== undefined ? { contentElementUid: match.contentElementUid, dataAvailable: match.hasAltData } : {};
}

function resolveTableMatch(element: Element, index: ContentFactsIndex): ContentMatchResult {
  const table = element.closest('table');
  const uid = table !== null ? matchTable(table, index) : undefined;
  return uid !== undefined ? { contentElementUid: uid } : {};
}

/**
 * Dispatches to the matcher appropriate for the given axe/HTML CodeSniffer rule id, correlating the live
 * offending DOM element against known database content (see ContentFactsService on the PHP side) instead of
 * relying on any particular template's markup conventions.
 */
export function resolveContentMatch(
  ruleId: string,
  element: Element | null,
  index: ContentFactsIndex,
): ContentMatchResult {
  if (element === null) {
    return {};
  }

  if (HEADING_RULES.has(ruleId)) {
    return resolveHeadingMatch(element, index);
  }
  if (IMAGE_RULES.has(ruleId)) {
    return resolveImageMatch(ruleId, element, index);
  }
  if (isDecorativeImageRule(ruleId)) {
    return resolveDecorativeImageMatch(element, index);
  }
  if (LINK_RULES.has(ruleId)) {
    return resolveLinkMatch(element, index);
  }
  if (TABLE_RULES.has(ruleId)) {
    return resolveTableMatch(element, index);
  }

  return {};
}
