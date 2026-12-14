import Notification from '@typo3/backend/notification.js';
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
    ui.useLabels({});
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

  it('creates the empty live region of the document when the module registers', () => {
    ui.register();

    const region = document.getElementById('a11y-text-contrast-live');
    expect(region?.getAttribute('role')).toBe('status');
    expect(region?.textContent).toBe('');
  });

  it('disables and relabels the button while the check runs and keeps the focus on it', async () => {
    fetchMock.mockReturnValue(new Promise(() => undefined));
    const button = document.querySelector('button') as HTMLButtonElement;

    void ui.analyze(button);

    expect(button.getAttribute('aria-disabled')).toBe('true');
    expect(button.classList.contains('disabled')).toBe(true);
    expect(button.textContent).toBe('Checking…');
    expect(document.activeElement).toBe(button);
    expect(liveRegion()).toBe('Checking the contrast of the text in the image.');
  });

  it('restores the button and its focus after a failed check', async () => {
    fetchMock.mockResolvedValue(response({ error: 'x', message: 'Access denied.' }, 403));
    const button = document.querySelector('button') as HTMLButtonElement;

    await ui.analyze(button);

    expect(button.textContent).toBe('Check contrast');
    expect(button.classList.contains('disabled')).toBe(false);
    expect(button.hasAttribute('aria-disabled')).toBe(false);
    expect(document.activeElement).toBe(button);
  });

  it('shows a successful check with a fresh button, not the busy one', async () => {
    fetchMock.mockResolvedValue(response({ html: ROW('Minor') }));

    await ui.analyze(document.querySelector('button') as HTMLButtonElement);

    const button = document.querySelector('button') as HTMLButtonElement;
    expect(button.textContent).toBe('Check contrast');
    expect(button.hasAttribute('aria-disabled')).toBe(false);
  });

  describe('dialog', () => {
    beforeEach(() => {
      // jsdom has no <dialog> behaviour.
      HTMLDialogElement.prototype.showModal = function (this: HTMLDialogElement) {
        this.setAttribute('open', '');
      };
      HTMLDialogElement.prototype.close = function (this: HTMLDialogElement) {
        this.removeAttribute('open');
        this.dispatchEvent(new Event('close'));
      };
    });

    it('has its own empty live region when it opens', async () => {
      fetchMock.mockResolvedValue(response({ html: ROW('stored') }));
      let regionAtOpen: Element | null = null;
      const original = HTMLDialogElement.prototype.showModal;
      HTMLDialogElement.prototype.showModal = function (this: HTMLDialogElement) {
        regionAtOpen = this.querySelector('[role="status"]');
        original.call(this);
      };

      await ui.openDialog('7', 'file.png');

      expect(regionAtOpen).not.toBeNull();
      expect((regionAtOpen as unknown as Element).textContent).toBe('');
    });

    it('announces inside the dialog, not in the inert document region', async () => {
      fetchMock
        .mockResolvedValueOnce(response({ html: ROW('stored') }))
        .mockResolvedValueOnce(response({ html: ROW('checked') }));
      await ui.openDialog('7', 'file.png');
      const dialog = document.querySelector('dialog') as HTMLDialogElement;

      await ui.analyze(dialog.querySelector('button') as HTMLButtonElement);

      expect(dialog.querySelector('[role="status"]')?.textContent).toContain('The contrast check is finished.');
      expect(liveRegion()).toBe('');
    });

    it('shows a failed show visibly as a notification', async () => {
      fetchMock.mockResolvedValue(response({ error: 'accessDenied', message: 'Access denied.' }, 403));

      await ui.openDialog('7', 'file.png');

      expect(Notification.error).toHaveBeenCalledWith('file.png', 'Access denied.');
      expect(document.querySelector('dialog')).toBeNull();
    });

    it('shows a network error as a notification with the generic message', async () => {
      fetchMock.mockRejectedValue(new Error('offline'));

      await ui.openDialog('7', 'file.png');

      expect(Notification.error).toHaveBeenCalledWith('file.png', 'The request failed.');
    });

    it('takes the close label from TYPO3.lang', async () => {
      (window as unknown as { TYPO3: { lang: Record<string, string> } }).TYPO3.lang = {
        'textContrast.button.close': 'Schließen',
      };
      fetchMock.mockResolvedValue(response({ html: ROW('stored') }));

      await ui.openDialog('7', 'file.png');

      expect(document.querySelector('dialog > button')?.textContent).toBe('Schließen');
    });

    it('takes the labels carried by the context menu entry before TYPO3.lang', async () => {
      ui.useLabels({ 'textContrast.button.close': 'Fermer', 'textContrast.button.busy': 'Vérification…' });
      fetchMock.mockResolvedValueOnce(response({ html: ROW('stored') })).mockReturnValue(new Promise(() => undefined));

      await ui.openDialog('7', 'file.png');
      const dialog = document.querySelector('dialog') as HTMLDialogElement;
      const button = dialog.querySelector('.t3js-a11y-text-contrast-analyze') as HTMLButtonElement;
      void ui.analyze(button);

      expect(dialog.querySelector(':scope > button')?.textContent).toBe('Fermer');
      expect(button.textContent).toBe('Vérification…');
    });
  });
});
