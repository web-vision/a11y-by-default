const CONTAINER = '.t3js-a11y-text-contrast[data-file-uid]';
const ANALYZE = '.t3js-a11y-text-contrast-analyze';
const DETAILS = '.t3js-a11y-text-contrast-details';
const ANALYZE_URL_KEY = 'a11y_by_default_text_contrast_analyze';
const SHOW_URL_KEY = 'a11y_by_default_text_contrast_show';
const LIVE_REGION_ID = 'a11y-text-contrast-live';
// English fallbacks keep the module usable where the label file is not in TYPO3.lang (the file list does not load it).
const FALLBACK_LABELS = {
    'textContrast.dialog.title': 'Contrast of text in the image',
    'textContrast.button.close': 'Close',
    'textContrast.status.working': 'Checking the contrast of the text in the image.',
    'textContrast.status.done': 'The contrast check is finished.',
    'textContrast.error.unknown': 'The request failed.',
};
function typo3() {
    return window.TYPO3 ?? {};
}
function translate(key) {
    return typo3().lang?.[key] ?? FALLBACK_LABELS[key] ?? key;
}
function toElement(html) {
    const template = document.createElement('template');
    template.innerHTML = html.trim();
    return template.content.firstElementChild;
}
function url(key, parameters) {
    const base = typo3().settings?.ajaxUrls?.[key] ?? '';
    return base + (base.includes('?') ? '&' : '?') + new URLSearchParams(parameters).toString();
}
/**
 * One polite live region for the whole document. The container that carries the button is replaced with the result,
 * so a region inside it would be gone before a screen reader announces it.
 */
function announce(message) {
    let region = document.getElementById(LIVE_REGION_ID);
    if (!region) {
        region = document.createElement('div');
        region.id = LIVE_REGION_ID;
        region.className = 'visually-hidden';
        region.setAttribute('role', 'status');
        region.setAttribute('aria-live', 'polite');
        document.body.appendChild(region);
    }
    region.textContent = message;
}
/**
 * The controller answers errors with `{error, message}` and the message is already in the language of the user,
 * which TYPO3.lang is not in the file list. Anything else (network, invalid JSON) is reported as unknown.
 */
async function readError(response) {
    try {
        const data = (await response.json());
        if (typeof data.message === 'string' && data.message !== '') {
            return data.message;
        }
    }
    catch {
        // Not the JSON of the controller: stays unknown.
    }
    return translate('textContrast.error.unknown');
}
async function request(requestUrl, method) {
    let response;
    try {
        response = await fetch(requestUrl, { method, credentials: 'same-origin' });
    }
    catch {
        throw new Error(translate('textContrast.error.unknown'));
    }
    if (!response.ok) {
        throw new Error(await readError(response));
    }
    const data = (await response.json());
    if (typeof data.html !== 'string') {
        throw new Error(translate('textContrast.error.unknown'));
    }
    return data.html;
}
/**
 * The text contrast check of an image: shows the stored result, starts a (paid) check on a click and announces
 * what happens. Errors are announced through the alert region of the container, so they reach screen readers.
 */
class TextContrastUi {
    /**
     * Delegated on the document: the result is rendered by FormEngine and replaced after every check.
     */
    register(target = document) {
        target.addEventListener('click', (event) => {
            const element = event.target;
            const analyzeButton = element?.closest(ANALYZE);
            if (analyzeButton) {
                event.preventDefault();
                void this.analyze(analyzeButton);
                return;
            }
            const detailsButton = element?.closest(DETAILS);
            if (detailsButton) {
                event.preventDefault();
                const container = detailsButton.closest(CONTAINER);
                if (container?.dataset.fileUid) {
                    void this.openDialog(container.dataset.fileUid, translate('textContrast.dialog.title'), detailsButton);
                }
            }
        });
    }
    async analyze(button) {
        const container = button.closest(CONTAINER);
        // Every click is a billed request, so the button does nothing while a check runs.
        if (!container || button.getAttribute('aria-busy') === 'true') {
            return;
        }
        const fileUid = container.dataset.fileUid ?? '';
        button.setAttribute('aria-busy', 'true');
        container.querySelector('[data-a11y-text-contrast-error]')?.remove();
        announce(translate('textContrast.status.working'));
        try {
            const html = await request(url(ANALYZE_URL_KEY, { fileUid, view: container.dataset.view ?? 'full' }), 'POST');
            const replacement = toElement(html);
            if (!replacement) {
                throw new Error(translate('textContrast.error.unknown'));
            }
            container.replaceWith(replacement);
            // The activated button is gone with the old markup, the focus would fall back to the document.
            replacement.querySelector(`${ANALYZE}, ${DETAILS}`)?.focus();
            announce(translate('textContrast.status.done') + ' ' + (replacement.textContent ?? '').replace(/\s+/g, ' ').trim());
            void this.refreshOthers(fileUid, replacement);
        }
        catch (error) {
            button.removeAttribute('aria-busy');
            const alert = document.createElement('p');
            alert.className = 'text-danger mb-0';
            alert.setAttribute('role', 'alert');
            alert.setAttribute('data-a11y-text-contrast-error', '');
            alert.textContent = error instanceof Error ? error.message : translate('textContrast.error.unknown');
            container.appendChild(alert);
        }
    }
    /**
     * Opens the stored result of a file in a modal dialog. It never starts a check by itself.
     */
    async openDialog(fileUid, title, trigger = null) {
        let html;
        try {
            html = await request(url(SHOW_URL_KEY, { fileUid, view: 'full' }), 'GET');
        }
        catch (error) {
            announce(error instanceof Error ? error.message : translate('textContrast.error.unknown'));
            return;
        }
        const dialog = document.createElement('dialog');
        dialog.className = 'a11y-text-contrast-dialog p-3';
        dialog.setAttribute('aria-label', title);
        const content = document.createElement('div');
        content.innerHTML = html;
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'btn btn-default mt-3';
        close.textContent = translate('textContrast.button.close');
        close.addEventListener('click', () => dialog.close());
        dialog.append(content, close);
        // The dialog sits in the document of its own, outside what the delegated listener of a form watches.
        dialog.addEventListener('click', (event) => {
            const analyzeButton = event.target?.closest(ANALYZE);
            if (analyzeButton) {
                event.preventDefault();
                event.stopPropagation();
                void this.analyze(analyzeButton);
            }
        });
        dialog.addEventListener('close', () => {
            dialog.remove();
            // The browser returns the focus on close; this covers a trigger that was re-rendered meanwhile.
            if (trigger?.isConnected) {
                trigger.focus();
            }
        });
        document.body.appendChild(dialog);
        dialog.showModal();
    }
    /**
     * One file can sit in several places of the same form, after a check all of them show the new result.
     */
    async refreshOthers(fileUid, except) {
        for (const container of Array.from(document.querySelectorAll(CONTAINER))) {
            if (container === except || container.dataset.fileUid !== fileUid) {
                continue;
            }
            try {
                const replacement = toElement(await request(url(SHOW_URL_KEY, { fileUid, view: container.dataset.view ?? 'row' }), 'GET'));
                if (replacement) {
                    container.replaceWith(replacement);
                }
            }
            catch {
                // The stale result stays until the next load, the check itself succeeded.
            }
        }
    }
}

const ui = new TextContrastUi();
/**
 * Callback module of the context menu entry. The file list does not load the label file into TYPO3.lang, so the
 * dialog title comes with the entry and the error messages come translated from the server.
 */
class TextContrastContextMenuActions {
    checkTextContrast(_table, _uid, dataset) {
        void ui.openDialog(dataset.fileUid ?? '', dataset.dialogTitle ?? '');
    }
}
var TextContrastContextMenu = new TextContrastContextMenuActions();

export { TextContrastContextMenu as default };
//# sourceMappingURL=text-contrast-context-menu.js.map
