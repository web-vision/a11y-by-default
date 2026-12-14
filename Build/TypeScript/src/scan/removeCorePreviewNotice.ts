/**
 * Takes the badge out that the core adds to a preview of the frontend (`#typo3-preview-info`): to a page in a
 * workspace, and to a hidden or access restricted page in the live workspace. It is not part of the page, and every
 * check would report it. Call it on the loaded scan copy of the page, before any check runs.
 */
export function removeCorePreviewNotice(page: Document): void {
  page.getElementById('typo3-preview-info')?.remove();
}
