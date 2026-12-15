/**
 * The size the page is laid out at for the scan. Contrast, target size and overlap depend on the layout, so the scan
 * sees the page at a common desktop size, as visitors do.
 */
export const SCAN_VIEWPORT = { width: 1280, height: 800 } as const;

/**
 * The hidden frame the page is scanned in: at the size of SCAN_VIEWPORT, but outside the visible area of the backend
 * and out of the accessibility tree and the tab order.
 */
export function createScanFrame(previewUri: string, title: string): HTMLIFrameElement {
  const iframe = document.createElement('iframe');
  iframe.src = previewUri;
  iframe.style.cssText = `position:absolute;width:${SCAN_VIEWPORT.width}px;height:${SCAN_VIEWPORT.height}px;left:-10000px;top:0;`;
  iframe.setAttribute('aria-hidden', 'true');
  iframe.setAttribute('tabindex', '-1');
  iframe.title = title;

  return iframe;
}
