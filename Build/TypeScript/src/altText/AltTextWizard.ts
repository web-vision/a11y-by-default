const BUTTON_SELECTOR = '.t3js-a11y-ai-generate-alt';
const AJAX_URL_KEY = 'a11y_by_default_generate_alt_text';

interface GenerationResponse {
  success: boolean;
  altText?: string;
  provider?: string;
  model?: string;
  errorKey?: string;
  errorCode?: number;
}

interface Typo3Global {
  lang?: Record<string, string>;
  settings?: { ajaxUrls?: Record<string, string> };
}

const FALLBACK_LABELS: Record<string, string> = {
  'aiAltText.status.working': 'Generating a suggestion.',
  'aiAltText.status.inserted':
    'Suggestion inserted into the alternative text field. Review it before you save. Written by {0} ({1}).',
  'aiAltText.error.unknown': 'An unknown error occurred.',
  'aiAltText.error.request': 'The request failed. Check the extension configuration and the network connection.',
};

function typo3(): Typo3Global {
  return ((window as unknown as Record<string, unknown>).TYPO3 as Typo3Global | undefined) ?? {};
}

// The wizard registers locallang_ai.xlf as inline label file, so these keys are in TYPO3.lang. The English
// fallbacks keep the module usable when it is loaded from somewhere that does not.
function translate(key: string): string {
  return typo3().lang?.[key] ?? FALLBACK_LABELS[key] ?? key;
}

function quote(value: string): string {
  return value.replace(/["\\]/g, '\\$&');
}

function setValue(input: Element | null, value: string): void {
  if (!(input instanceof HTMLInputElement || input instanceof HTMLTextAreaElement)) {
    return;
  }
  input.value = value;
  input.dispatchEvent(new Event('change', { bubbles: true }));
}

/**
 * Suggests an alternative text for the image of a record. The wizard only fills the field: the editor reads the
 * suggestion, corrects it and saves. The state is announced through two live regions of the wizard, a polite one
 * for progress and success and an alert one for errors. The button keeps the focus while it works, it is marked
 * busy instead of being disabled.
 */
export class AltTextWizard {
  public register(target: Document = document): void {
    target.addEventListener('click', (event) => {
      void this.handleClick(event);
    });
  }

  public async handleClick(event: Event): Promise<void> {
    const button = (event.target as Element | null)?.closest<HTMLButtonElement>(BUTTON_SELECTOR);
    if (!button) {
      return;
    }
    event.preventDefault();

    if (button.getAttribute('aria-busy') === 'true') {
      return;
    }

    const { recordUid, fileUid, pid, languageUid, recordTable, targetField } = button.dataset;
    const hasRecord = Boolean(recordUid) || Boolean(fileUid && pid);
    if (!hasRecord || !recordTable || !targetField) {
      return;
    }

    const wrapper = button.closest('.t3js-a11y-ai-alt-text');
    const status = wrapper?.querySelector('[data-a11y-ai-status]') ?? null;
    const error = wrapper?.querySelector('[data-a11y-ai-error]') ?? null;
    const setText = (element: Element | null, text: string): void => {
      if (element) {
        element.textContent = text;
      }
    };

    setText(error, '');
    setText(status, translate('aiAltText.status.working'));
    button.setAttribute('aria-busy', 'true');

    // A saved record is looked up by its uid; a new reference has none yet, so the wizard hands over the selected
    // file and the page it will land on.
    const params = new URLSearchParams(
      recordUid
        ? { recordUid, recordTable }
        : { fileUid: fileUid ?? '', pid: pid ?? '', languageUid: languageUid ?? '0', recordTable },
    );

    try {
      const baseUrl = typo3().settings?.ajaxUrls?.[AJAX_URL_KEY] ?? '';
      const response = await fetch(baseUrl + (baseUrl.includes('?') ? '&' : '?') + params.toString(), {
        method: 'POST',
        credentials: 'same-origin',
      });
      const data = (await response.json()) as GenerationResponse;

      if (!data.success || typeof data.altText !== 'string') {
        const message = translate(data.errorKey ?? 'aiAltText.error.unknown');
        setText(status, '');
        setText(error, message.replace('{0}', String(data.errorCode ?? '')));
        return;
      }

      const root = button.ownerDocument;
      setValue(root.querySelector('[data-formengine-input-name="' + quote(targetField) + '"]'), data.altText);
      setValue(root.querySelector('[name="' + quote(targetField) + '"]'), data.altText);

      setText(
        status,
        translate('aiAltText.status.inserted')
          .replace('{0}', data.provider ?? '')
          .replace('{1}', data.model ?? ''),
      );
    } catch {
      setText(status, '');
      setText(error, translate('aiAltText.error.request'));
    } finally {
      button.removeAttribute('aria-busy');
    }
  }
}
