import { buildImageFindingsModel } from './imageFindingsModel';
import {
  otherLanguagesText,
  renderElementHint,
  renderImageFindings,
  renderScanFailed,
  statusText,
} from './imageFindingsView';
import { Typo3Backend } from '../backend/Typo3Backend';
import type { ImageFindingsModel } from './imageFindingsModel';
import type { EditorFinding, ScanResult } from '../types';

const CONTAINER = '[data-a11y-image-findings]';

/** The language of the column a list belongs to; null for the one list above the page. */
function languageOf(container: HTMLElement): number | null {
  const language = container.dataset['language'];
  return language !== undefined && /^\d+$/.test(language) ? parseInt(language, 10) : null;
}

/**
 * The list a scan is about: the one of the page and, in the language comparison view, of the language column
 * whose summary scanned.
 */
function findContainer(pageUid: unknown, language: unknown): HTMLElement | null {
  const wanted = language === undefined || language === null ? null : Number(language);
  for (const container of document.querySelectorAll<HTMLElement>(CONTAINER)) {
    if (Number(container.dataset['pageUid']) === Number(pageUid) && languageOf(container) === wanted) {
      return container;
    }
  }
  return null;
}

function groupHeadingLevel(container: HTMLElement): number {
  const level = Number(container.dataset['groupHeadingLevel']);
  return Number.isInteger(level) && level >= 2 && level <= 6 ? level : 3;
}

function fill(container: HTMLElement, html: string): void {
  const body = container.querySelector<HTMLElement>('[data-a11y-image-findings-body]');
  if (body !== null) {
    body.innerHTML = html;
  }
  container.setAttribute('aria-busy', 'false');
}

/**
 * The list above the page has the note in its footer. The lists of the language columns share one above the
 * page: the server counts against all columns, so every column gets the same number.
 */
function otherLanguagesNote(container: HTMLElement): HTMLElement | null {
  const selector = '[data-a11y-image-findings-other-languages]';
  return (
    container.querySelector<HTMLElement>(selector) ??
    (languageOf(container) !== null
      ? document.querySelector<HTMLElement>(`${selector}[data-page-uid="${Number(container.dataset['pageUid'])}"]`)
      : null)
  );
}

function showOtherLanguages(container: HTMLElement, model: ImageFindingsModel): void {
  const note = otherLanguagesNote(container);
  if (note !== null) {
    note.textContent = otherLanguagesText(model);
    note.hidden = model.otherLanguages <= 0;
  }
}

const lll = (key: string): string => Typo3Backend.getLabel(key);

/** Same value as `ImageCheckScanSettingsListener::PROVIDER_IDENTIFIER` in PHP. */
const PROVIDER = 'image-check';

// Per list: the columns of the language comparison view are checked again independently.
const rechecking = new WeakSet<HTMLElement>();

function recheckButton(container: HTMLElement): HTMLButtonElement | null {
  return container.querySelector<HTMLButtonElement>('[data-a11y-image-findings-recheck]');
}

/**
 * A disabled button would lose the focus the moment it is pressed, so it is only marked as disabled and
 * ignores clicks while it is.
 */
function setRecheckState(container: HTMLElement, state: 'ready' | 'busy' | 'unavailable'): void {
  const button = recheckButton(container);
  if (button === null) {
    return;
  }
  const inactive = state !== 'ready';
  button.setAttribute('aria-disabled', inactive ? 'true' : 'false');
  button.classList.toggle('disabled', inactive);
  const label = button.querySelector('[data-a11y-image-findings-recheck-label]');
  if (label !== null) {
    label.textContent = (state === 'busy' ? button.dataset['labelBusy'] : button.dataset['labelIdle']) ?? '';
  }
}

function announce(container: HTMLElement, text: string): void {
  const live = container.querySelector<HTMLElement>('[data-a11y-image-findings-live]');
  if (live !== null) {
    live.textContent = text;
  }
}

/**
 * One notice per content element, appended to the frame the page module draws around every element, whatever
 * its preview renderer. What the editor opened or focused stays so after the lists are rebuilt.
 *
 * @param scope names the list the notices belong to, the language of its column in the language comparison view
 */
export function renderElementHints(model: ImageFindingsModel, scope = ''): void {
  const expanded = new Set<string>();
  let focused: string | null = null;
  document.querySelectorAll<HTMLElement>('[data-a11y-element-hint]').forEach((hint) => {
    // Each list owns the notices it added; the ones of another language column stay.
    if ((hint.dataset['a11yElementHintScope'] ?? '') !== scope) {
      return;
    }
    const uid = hint.dataset['a11yElementHint'] ?? '';
    if (hint.querySelector('[data-a11y-element-hint-toggle]')?.getAttribute('aria-expanded') === 'true') {
      expanded.add(uid);
    }
    if (hint.contains(document.activeElement)) {
      focused = uid;
    }
    hint.remove();
  });

  for (const group of model.groups) {
    if (group.contentElementUid <= 0) {
      continue;
    }
    const frame = document.querySelector<HTMLElement>(
      `#element-tt_content-${group.contentElementUid} .t3-page-ce-element`,
    );
    const uid = String(group.contentElementUid);
    // An element in "all languages" has its findings in the list of every column, but one notice.
    if (frame === null || frame.querySelector(`[data-a11y-element-hint="${uid}"]`) !== null) {
      continue;
    }
    frame.insertAdjacentHTML('beforeend', renderElementHint(group, expanded.has(uid)));
    const hint = frame.querySelector<HTMLElement>(`[data-a11y-element-hint="${uid}"]`);
    if (hint !== null) {
      hint.dataset['a11yElementHintScope'] = scope;
    }
    const toggle = hint?.querySelector<HTMLElement>('[data-a11y-element-hint-toggle]') ?? null;
    const list = hint?.querySelector<HTMLElement>('ul') ?? null;
    toggle?.addEventListener('click', () => {
      const open = toggle.getAttribute('aria-expanded') !== 'true';
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (list !== null) {
        list.hidden = !open;
      }
      toggle
        .querySelector('typo3-backend-icon')
        ?.setAttribute('identifier', open ? 'actions-chevron-up' : 'actions-chevron-down');
    });
    if (focused === uid) {
      toggle?.focus();
    }
  }
}

interface ScanEventDetail {
  pageUid?: number;
  /** Set by the summary of a language column in the language comparison view. */
  language?: number;
  result?: ScanResult;
  /** The findings of the scan the summary classified for the editor. */
  editorFindings?: EditorFinding[];
}

export function onScanFinished(detail: ScanEventDetail | null | undefined): void {
  if (detail === undefined || detail === null || detail.result === undefined) {
    return;
  }
  const container = findContainer(detail.pageUid, detail.language);
  if (container === null) {
    return;
  }
  const model = buildImageFindingsModel(
    detail.result,
    Array.isArray(detail.editorFindings) ? detail.editorFindings : [],
  );
  fill(container, renderImageFindings(model, groupHeadingLevel(container)));
  showOtherLanguages(container, model);
  renderElementHints(model, container.dataset['language'] ?? '');
  setRecheckState(container, 'ready');

  if (rechecking.delete(container)) {
    // The summary has written its own status already; the result of the button is said in the region next to it.
    announce(
      container,
      model.providerFailed ? lll('recheck.failed') : lll('recheck.done').replace('%d', String(model.count)),
    );
    return;
  }

  // The event comes after the summary has written its status, so this is announced as an addition to it.
  const status =
    container.closest('[data-a11y-summary]')?.querySelector<HTMLElement>('[data-a11y-summary-status]') ??
    document.querySelector<HTMLElement>('[data-a11y-summary-status]');
  if (status !== null) {
    status.querySelector('[data-a11y-image-findings-status]')?.remove();
    const announcement = document.createElement('span');
    announcement.className = 'visually-hidden';
    announcement.dataset['a11yImageFindingsStatus'] = '';
    announcement.textContent = statusText(model);
    status.append(announcement);
  }
}

export function onScanFailed(detail: ScanEventDetail | null | undefined): void {
  const container = detail === undefined || detail === null ? null : findContainer(detail.pageUid, detail.language);
  if (container === null) {
    return;
  }
  if (rechecking.delete(container)) {
    // The list the editor sees is still the last good one, so it stays.
    container.setAttribute('aria-busy', 'false');
    setRecheckState(container, 'unavailable');
    announce(container, lll('recheck.failed'));
    return;
  }
  fill(container, renderScanFailed());
  const note = container.querySelector<HTMLElement>('[data-a11y-image-findings-other-languages]');
  if (note !== null) {
    note.hidden = true;
  }
  setRecheckState(container, 'unavailable');
}

function languageDetail(container: HTMLElement): { language?: number } {
  const language = languageOf(container);
  return language === null ? {} : { language };
}

/**
 * Fetches the image data of the page again. The summary does the work, it owns the scan result, and answers
 * with the same events as after the scan.
 */
export function onRecheck(container: HTMLElement): void {
  const button = recheckButton(container);
  if (rechecking.has(container) || button === null || button.getAttribute('aria-disabled') === 'true') {
    return;
  }
  rechecking.add(container);
  container.setAttribute('aria-busy', 'true');
  setRecheckState(container, 'busy');
  announce(container, '');
  document.dispatchEvent(
    new CustomEvent('a11y-by-default:recheck-provider', {
      detail: { pageUid: Number(container.dataset['pageUid']), ...languageDetail(container), identifier: PROVIDER },
    }),
  );
}

function bindRecheck(): void {
  document.querySelectorAll<HTMLElement>(CONTAINER).forEach((container) => {
    recheckButton(container)?.addEventListener('click', () => onRecheck(container));
  });
}

document.addEventListener('a11y-by-default:scan-finished', (event) => onScanFinished((event as CustomEvent).detail));
document.addEventListener('a11y-by-default:scan-failed', (event) => onScanFailed((event as CustomEvent).detail));

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bindRecheck);
} else {
  bindRecheck();
}
