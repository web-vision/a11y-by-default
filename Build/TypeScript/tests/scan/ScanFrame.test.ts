import { createScanFrame, SCAN_VIEWPORT } from '../../src/scan/ScanFrame';

describe('createScanFrame', () => {
  it('lays the page out at a desktop size, so the scan sees what visitors see', () => {
    const iframe = createScanFrame('/preview', 'Scan preview');

    expect(SCAN_VIEWPORT).toEqual({ width: 1280, height: 800 });
    expect(iframe.style.width).toBe('1280px');
    expect(iframe.style.height).toBe('800px');
  });

  it('keeps the frame outside the visible area of the backend', () => {
    const iframe = createScanFrame('/preview', 'Scan preview');

    expect(iframe.style.position).toBe('absolute');
    expect(parseInt(iframe.style.left, 10) + parseInt(iframe.style.width, 10)).toBeLessThanOrEqual(0);
  });

  it('keeps the frame out of the accessibility tree and the tab order', () => {
    const iframe = createScanFrame('/preview?id=1', 'Scan preview');

    expect(iframe.getAttribute('src')).toBe('/preview?id=1');
    expect(iframe.getAttribute('aria-hidden')).toBe('true');
    expect(iframe.getAttribute('tabindex')).toBe('-1');
    expect(iframe.title).toBe('Scan preview');
  });
});
