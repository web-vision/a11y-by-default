import { AltTextWizard } from '../../src/altText/AltTextWizard';

const TARGET = 'data[sys_file_reference][5][alternative]';

function renderWizard(attributes = 'data-record-uid="5"'): HTMLButtonElement {
  document.body.innerHTML = `
    <input type="text" data-formengine-input-name="${TARGET}" value="">
    <input type="hidden" name="${TARGET}" value="">
    <div class="t3js-a11y-ai-alt-text">
      <button type="button" class="t3js-a11y-ai-generate-alt" ${attributes}
        data-record-table="sys_file_reference" data-target-field="${TARGET}">Suggest</button>
      <p role="status" aria-live="polite" data-a11y-ai-status></p>
      <p role="alert" data-a11y-ai-error></p>
    </div>`;
  return document.querySelector('button') as HTMLButtonElement;
}

function jsonResponse(body: unknown, status = 200): Response {
  return { ok: status < 300, status, json: async () => body } as unknown as Response;
}

const status = (): string => document.querySelector('[data-a11y-ai-status]')?.textContent ?? '';
const error = (): string => document.querySelector('[data-a11y-ai-error]')?.textContent ?? '';

describe('AltTextWizard', () => {
  let fetchMock: jest.Mock;
  let wizard: AltTextWizard;

  beforeEach(() => {
    fetchMock = jest.fn();
    (global as unknown as Record<string, unknown>).fetch = fetchMock;
    (window as unknown as Record<string, unknown>).TYPO3 = {
      lang: { 'aiAltText.error.generationFailed': 'Failed (error {0}).' },
      settings: { ajaxUrls: { a11y_by_default_generate_alt_text: '/typo3/ajax/a11y?token=abc' } },
    };
    wizard = new AltTextWizard();
  });

  it('posts the record and inserts the suggestion into both fields', async () => {
    const button = renderWizard();
    fetchMock.mockResolvedValue(
      jsonResponse({ success: true, altText: 'A red bike', provider: 'anthropic', model: 'm' }),
    );
    const changed = jest.fn();
    document.addEventListener('change', changed);

    await wizard.handleClick({ target: button, preventDefault: jest.fn() } as unknown as Event);

    expect(fetchMock).toHaveBeenCalledTimes(1);
    const [url, options] = fetchMock.mock.calls[0];
    expect(url).toBe('/typo3/ajax/a11y?token=abc&recordUid=5&recordTable=sys_file_reference');
    expect(options.method).toBe('POST');
    expect((document.querySelector('[data-formengine-input-name]') as HTMLInputElement).value).toBe('A red bike');
    expect((document.querySelector('input[type=hidden]') as HTMLInputElement).value).toBe('A red bike');
    expect(changed).toHaveBeenCalledTimes(2);
    expect(status()).toContain('Suggestion inserted');
    expect(status()).toContain('anthropic');
    expect(error()).toBe('');
    expect(button.hasAttribute('aria-busy')).toBe(false);
    document.removeEventListener('change', changed);
  });

  it('sends file and page for a record that is not saved yet', async () => {
    const button = renderWizard('data-file-uid="7" data-pid="3" data-language-uid="1"');
    fetchMock.mockResolvedValue(jsonResponse({ success: true, altText: 'x', provider: 'p', model: 'm' }));

    await wizard.handleClick({ target: button, preventDefault: jest.fn() } as unknown as Event);

    expect(fetchMock.mock.calls[0][0]).toContain('fileUid=7&pid=3&languageUid=1&recordTable=sys_file_reference');
  });

  it('announces a failed generation as an alert and leaves the field alone', async () => {
    const button = renderWizard();
    fetchMock.mockResolvedValue(
      jsonResponse({ success: false, errorKey: 'aiAltText.error.generationFailed', errorCode: 1234 }, 500),
    );

    await wizard.handleClick({ target: button, preventDefault: jest.fn() } as unknown as Event);

    expect(error()).toBe('Failed (error 1234).');
    expect(status()).toBe('');
    expect((document.querySelector('[data-formengine-input-name]') as HTMLInputElement).value).toBe('');
  });

  it('announces a network failure as an alert', async () => {
    const button = renderWizard();
    fetchMock.mockRejectedValue(new Error('offline'));

    await wizard.handleClick({ target: button, preventDefault: jest.fn() } as unknown as Event);

    expect(error()).toContain('The request failed');
    expect(button.hasAttribute('aria-busy')).toBe(false);
  });

  it('marks the button busy, keeps it enabled and ignores a second click meanwhile', async () => {
    const button = renderWizard();
    let resolve: (response: Response) => void = () => undefined;
    fetchMock.mockReturnValue(new Promise<Response>((r) => (resolve = r)));

    const first = wizard.handleClick({ target: button, preventDefault: jest.fn() } as unknown as Event);
    expect(button.getAttribute('aria-busy')).toBe('true');
    expect(button.disabled).toBe(false);
    expect(status()).toContain('Generating');

    await wizard.handleClick({ target: button, preventDefault: jest.fn() } as unknown as Event);
    expect(fetchMock).toHaveBeenCalledTimes(1);

    resolve(jsonResponse({ success: true, altText: 'x', provider: 'p', model: 'm' }));
    await first;
    expect(button.hasAttribute('aria-busy')).toBe(false);
  });

  it('ignores clicks that are not on the wizard button', async () => {
    renderWizard();
    const other = document.createElement('div');

    await wizard.handleClick({ target: other, preventDefault: jest.fn() } as unknown as Event);

    expect(fetchMock).not.toHaveBeenCalled();
  });
});
