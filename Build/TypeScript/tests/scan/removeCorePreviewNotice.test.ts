import { removeCorePreviewNotice } from '../../src/scan/removeCorePreviewNotice';

describe('removeCorePreviewNotice', () => {
  it('removes the preview badge of the core and keeps the page', () => {
    const page = new DOMParser().parseFromString(
      '<html><body><main><h1>Page</h1></main><div id="typo3-preview-info">Preview</div></body></html>',
      'text/html',
    );

    removeCorePreviewNotice(page);

    expect(page.body.innerHTML).toBe('<main><h1>Page</h1></main>');
  });

  it('leaves a page without the badge as it is', () => {
    const page = new DOMParser().parseFromString('<html><body><main><h1>Page</h1></main></body></html>', 'text/html');

    removeCorePreviewNotice(page);

    expect(page.body.innerHTML).toBe('<main><h1>Page</h1></main>');
  });
});
