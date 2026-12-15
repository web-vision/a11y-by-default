/** The preview of the page answered with an error page; its findings would not be the page's. */
export class PreviewErrorResponse extends Error {
  constructor(readonly status: number) {
    super(`The preview answered with HTTP status ${status}.`);
    this.name = 'PreviewErrorResponse';
  }
}

/**
 * Rejects a preview that answered with anything but a success status, read from the navigation timing of the frame.
 * A browser without the navigation timing or its response status reports none or 0, and the preview is scanned.
 */
export function assertPreviewAnswered(iframe: HTMLIFrameElement): void {
  const performance = iframe.contentWindow?.performance;
  if (typeof performance?.getEntriesByType !== 'function') {
    return;
  }
  const [entry] = performance.getEntriesByType('navigation') as Array<{ responseStatus?: number }>;
  const status = entry?.responseStatus;
  if (typeof status === 'number' && status > 0 && (status < 200 || status >= 300)) {
    throw new PreviewErrorResponse(status);
  }
}
