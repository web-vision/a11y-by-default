import { evaluateImageElement, isDecorativeImageRule } from '../checks/DecorativeImageRules';
import type { ContentFactsIndex } from '../ContentFacts';
import { findMarkedContentElementUid } from './ContentElementMarkers';
import { matchHeadingText } from './HeadingMatcher';
import { matchImageSource } from './ImageMatcher';
import { matchLink } from './LinkMatcher';
import { isStoredMarkup } from './StoredMarkup';
import { matchTable } from './TableMatcher';

export interface ContentMatchResult {
  contentElementUid?: number;
  dataAvailable?: boolean;
  /** The stored file name of the content element image the node shows. */
  fileName?: string;
  rawMarkup?: boolean;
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

function resolveRuleMatch(ruleId: string, element: Element, index: ContentFactsIndex): ContentMatchResult {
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

/**
 * Dispatches to the matcher appropriate for the given axe/HTML CodeSniffer rule id, correlating the live
 * offending DOM element against known database content (see ContentFactsService on the PHP side) instead of
 * relying on any particular template's markup conventions. A node no matcher assigns belongs to the content element
 * of the page whose markers enclose it, as long as the stored texts of that element contain the node. Markup the
 * template renders between the markers, such as an icon or a heading of an empty header field, stays unassigned.
 */
export function resolveContentMatch(
  ruleId: string,
  element: Element | null,
  index: ContentFactsIndex,
): ContentMatchResult {
  if (element === null) {
    return {};
  }

  const match = resolveRuleMatch(ruleId, element, index);
  if (match.contentElementUid !== undefined) {
    return withRawMarkup(match, index);
  }
  const markedUid = findMarkedContentElementUid(element);
  if (markedUid === undefined || !index.contentElementUids.has(markedUid)) {
    return match;
  }

  return isStoredMarkup(element, index.storedMarkup.get(markedUid) ?? [])
    ? withRawMarkup({ contentElementUid: markedUid }, index)
    : match;
}

function withRawMarkup(match: ContentMatchResult, index: ContentFactsIndex): ContentMatchResult {
  return match.contentElementUid !== undefined && index.rawMarkupUids?.has(match.contentElementUid) === true
    ? { ...match, rawMarkup: true }
    : match;
}
