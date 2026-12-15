import { assertPreviewAnswered, PreviewErrorResponse } from '../../src/scan/PreviewResponse';

function iframeAnswering(entries: unknown[]): HTMLIFrameElement {
  const iframe = document.createElement('iframe');
  Object.defineProperty(iframe, 'contentWindow', {
    value: { performance: { getEntriesByType: (type: string) => (type === 'navigation' ? entries : []) } },
  });
  return iframe;
}

describe('assertPreviewAnswered', () => {
  it.each([500, 404, 403, 302])('rejects a preview that answered with status %i', (status) => {
    expect(() => assertPreviewAnswered(iframeAnswering([{ responseStatus: status }]))).toThrow(PreviewErrorResponse);
  });

  it('carries the status of the answer', () => {
    try {
      assertPreviewAnswered(iframeAnswering([{ responseStatus: 503 }]));
    } catch (error) {
      expect((error as PreviewErrorResponse).status).toBe(503);
    }
    expect.assertions(1);
  });

  it.each([200, 204])('accepts a preview that answered with status %i', (status) => {
    expect(() => assertPreviewAnswered(iframeAnswering([{ responseStatus: status }]))).not.toThrow();
  });

  // Browsers without the response status report none, or 0; the preview is scanned as before.
  it.each([[[{}]], [[{ responseStatus: 0 }]], [[]]])('accepts a preview whose status is unknown (%j)', (entries) => {
    expect(() => assertPreviewAnswered(iframeAnswering(entries))).not.toThrow();
  });

  it('accepts a preview whose window has no navigation timing', () => {
    const iframe = document.createElement('iframe');
    Object.defineProperty(iframe, 'contentWindow', { value: { performance: {} } });

    expect(() => assertPreviewAnswered(iframe)).not.toThrow();
  });

  it('accepts a preview without a window', () => {
    expect(() => assertPreviewAnswered(document.createElement('iframe'))).not.toThrow();
  });
});
