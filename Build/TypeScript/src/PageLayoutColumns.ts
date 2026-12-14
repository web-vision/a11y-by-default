/**
 * The header cell of a language column in the language comparison view of the page module. TYPO3 13.4 and 14.3
 * draw it with the same class and attribute, and the drag and drop of the page module reads the language of a
 * column from the same cell.
 */
export function findColumnHeader(language: number): HTMLElement | null {
  return document.querySelector<HTMLElement>(`.t3-page-column-lang-name[data-language-uid="${language}"]`);
}

/**
 * Moves the summary of a language into the header of its column, below what the page module shows there.
 * Without the column (changed markup, a view built by another extension) the summary stays where it was
 * rendered, above the page, and keeps the heading that names its language.
 */
export function placeInColumn(summary: HTMLElement, language: number): boolean {
  const header = findColumnHeader(language);
  if (header === null) {
    return false;
  }
  if (summary.parentElement !== header) {
    header.append(summary);
  }
  summary.classList.add('mt-2');
  summary.dataset['a11yInColumn'] = '';
  // The column header names the language already.
  summary.querySelector<HTMLElement>('[data-a11y-summary-language]')?.setAttribute('hidden', '');
  return true;
}
