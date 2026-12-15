const OPENING_MARKER = /^a11y-ce:(\d+)$/;
const CLOSING_MARKER = /^\/a11y-ce:(\d+)$/;

/**
 * The content element a node is rendered in, read from the HTML comments the frontend puts around every content
 * element when the page is rendered for the scan (`<!--a11y-ce:12-->…<!--/a11y-ce:12-->`). Of nested content
 * elements, e.g. one shown through a shortcut, the innermost one is returned.
 */
export function findMarkedContentElementUid(node: Element): number | undefined {
  const page = node.ownerDocument;
  const comments = page.createTreeWalker(page, NodeFilter.SHOW_COMMENT);
  const openContentElements: number[] = [];

  for (let comment = comments.nextNode(); comment !== null; comment = comments.nextNode()) {
    if ((node.compareDocumentPosition(comment) & Node.DOCUMENT_POSITION_PRECEDING) === 0) {
      break;
    }
    const text = comment.nodeValue ?? '';
    const opening = OPENING_MARKER.exec(text);
    if (opening !== null) {
      openContentElements.push(Number(opening[1]));
      continue;
    }
    const closing = CLOSING_MARKER.exec(text);
    if (closing !== null) {
      const closedUid = Number(closing[1]);
      const position = openContentElements.lastIndexOf(closedUid);
      if (position !== -1) {
        openContentElements.length = position;
      }
    }
  }

  return openContentElements[openContentElements.length - 1];
}
