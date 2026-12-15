import { normalizeText } from '../ContentFacts';

/**
 * Attributes the rendering of a stored text keeps. Link targets, image sources, classes and ids are changed or added
 * by the rendering, so they cannot tell the markup of the editor from the one of the template.
 */
const KEPT_ATTRIBUTES = ['role', 'lang', 'tabindex', 'type', 'name', 'scope', 'headers', 'summary', 'alt', 'for'];

function keptAttributes(element: Element): string {
  return element
    .getAttributeNames()
    .filter((name) => KEPT_ATTRIBUTES.includes(name) || name.startsWith('aria-'))
    .sort()
    .map((name) => `${name}=${element.getAttribute(name) ?? ''}`)
    .join(' ');
}

function isSameElement(rendered: Element, stored: Element): boolean {
  return (
    normalizeText(rendered.textContent ?? '') === normalizeText(stored.textContent ?? '') &&
    keptAttributes(rendered) === keptAttributes(stored)
  );
}

/**
 * Whether the stored texts of a content element contain the rendered element: the same tag with the same text and
 * the same attributes the rendering keeps. Such an element comes from the editor; an element the stored texts do not
 * contain is added by the template, even when it is rendered between the markers of the content element.
 */
export function isStoredMarkup(rendered: Element, storedTexts: readonly string[]): boolean {
  if (storedTexts.length === 0) {
    return false;
  }
  const stored = new DOMParser().parseFromString(`<body>${storedTexts.join('\n')}</body>`, 'text/html');
  const candidates = stored.body.getElementsByTagName(rendered.localName);

  return [...candidates].some((candidate) => isSameElement(rendered, candidate));
}
