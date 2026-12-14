import { TextContrastUi } from '../../src/textContrast/TextContrastUi';

const ROW = (label: string): string =>
  `<div class="t3js-a11y-text-contrast" data-file-uid="7" data-view="row">${label}
    <button type="button" class="t3js-a11y-text-contrast-analyze">Check contrast</button></div>`;

function response(body: unknown, status = 200): Response {
  return { ok: status < 300, status, json: async () => body } as unknown as Response;
}

const liveRegion = (): string => document.getElementById('a11y-text-contrast-live')?.textContent ?? '';

describe('TextContrastUi', () => {
  let fetchMock: jest.Mock;
  let ui: TextContrastUi;

  beforeEach(() => {
    document.body.innerHTML = ROW('not checked');
    fetchMock = jest.fn();
    (global as unknown as Record<string, unknown>).fetch = fetchMock;
    (window as unknown as Record<string, unknown>).TYPO3 = {
      settings: {
        ajaxUrls: {
          a11y_by_default_text_contrast_analyze: '/typo3/ajax/analyze?token=a',
          a11y_by_default_text_contrast_show: '/typo3/ajax/show?token=s',
        },
      },
    };
    ui = new TextContrastUi();
  });

  it('posts the file, replaces the result, moves the focus and announces it', async () => {
    fetchMock.mockResolvedValue(response({ html: ROW('Minor, weakest 3.2 : 1') }));
    const button = document.querySelector('button') as HTMLButtonElement;

    await ui.analyze(button);

    const [url, options] = fetchMock.mock.calls[0];
    expect(url).toBe('/typo3/ajax/analyze?token=a&fileUid=7&view=row');
    expect(options.method).toBe('POST');
    expect(document.body.textContent).toContain('weakest 3.2');
    expect(document.activeElement?.className).toContain('t3js-a11y-text-contrast-analyze');
    expect(liveRegion()).toContain('The contrast check is finished.');
  });

  it('does not start a second request while one is running', async () => {
    fetchMock.mockReturnValue(new Promise(() => undefined));
    const button = document.querySelector('button') as HTMLButtonElement;

    void ui.analyze(button);
    await ui.analyze(button);

    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(button.getAttribute('aria-busy')).toBe('true');
  });

  it('shows the message of the controller as an alert and frees the button', async () => {
    fetchMock.mockResolvedValue(response({ error: 'accessDenied', message: 'Access denied.' }, 403));
    const button = document.querySelector('button') as HTMLButtonElement;

    await ui.analyze(button);

    const alert = document.querySelector('[role="alert"]');
    expect(alert?.textContent).toBe('Access denied.');
    expect(button.hasAttribute('aria-busy')).toBe(false);
  });

  it('falls back to a generic message when the answer is not the JSON of the controller', async () => {
    fetchMock.mockResolvedValue({ ok: false, status: 500, json: async () => Promise.reject(new Error('x')) });

    await ui.analyze(document.querySelector('button') as HTMLButtonElement);

    expect(document.querySelector('[role="alert"]')?.textContent).toBe('The request failed.');
  });

  it('refreshes other places that show the same file after a check', async () => {
    document.body.innerHTML = ROW('first') + ROW('second');
    fetchMock
      .mockResolvedValueOnce(response({ html: ROW('first checked') }))
      .mockResolvedValueOnce(response({ html: ROW('second checked') }));

    await ui.analyze(document.querySelector('button') as HTMLButtonElement);
    await new Promise((resolve) => setTimeout(resolve, 0));

    expect(fetchMock.mock.calls[1][0]).toBe('/typo3/ajax/show?token=s&fileUid=7&view=row');
    expect(document.body.textContent).toContain('second checked');
  });
});
