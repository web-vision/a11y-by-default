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
import type { ScanResult } from '../types';

const CONTAINER = '[data-a11y-image-findings]';

function findContainer(pageUid: unknown): HTMLElement | null {
  const container = document.querySelector<HTMLElement>(CONTAINER);
  if (container === null || Number(container.dataset['pageUid']) !== Number(pageUid)) {
    return null;
  }
  return container;
}

function fill(container: HTMLElement, html: string): void {
  const body = container.querySelector<HTMLElement>('[data-a11y-image-findings-body]');
  if (body !== null) {
    body.innerHTML = html;
  }
  container.setAttribute('aria-busy', 'false');
}

function showOtherLanguages(container: HTMLElement, model: ImageFindingsModel): void {
  const note = container.querySelector<HTMLElement>('[data-a11y-image-findings-other-languages]');
  if (note !== null) {
    note.textContent = otherLanguagesText(model);
    note.hidden = model.otherLanguages <= 0;
  }
}

const lll = (key: string): string => Typo3Backend.getLabel(key);

/** Same value as `ImageCheckScanSettingsListener::PROVIDER_IDENTIFIER` in PHP. */
const PROVIDER = 'image-check';

let rechecking = false;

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
 */
export function renderElementHints(model: ImageFindingsModel): void {
  const expanded = new Set<string>();
  let focused: string | null = null;
  document.querySelectorAll<HTMLElement>('[data-a11y-element-hint]').forEach((hint) => {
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
    if (frame === null) {
      continue;
    }
    const uid = String(group.contentElementUid);
    frame.insertAdjacentHTML('beforeend', renderElementHint(group, expanded.has(uid)));
    const hint = frame.querySelector<HTMLElement>(`[data-a11y-element-hint="${uid}"]`);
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

export function onScanFinished(detail: { pageUid?: number; result?: ScanResult } | null | undefined): void {
  if (detail === undefined || detail === null || detail.result === undefined) {
    return;
  }
  const container = findContainer(detail.pageUid);
  if (container === null) {
    return;
  }
  const model = buildImageFindingsModel(detail.result);
  fill(container, renderImageFindings(model));
  showOtherLanguages(container, model);
  renderElementHints(model);
  setRecheckState(container, 'ready');

  if (rechecking) {
    // The summary has written its own status already; the result of the button is said in the region next to it.
    rechecking = false;
    announce(
      container,
      model.providerFailed ? lll('recheck.failed') : lll('recheck.done').replace('%d', String(model.count)),
    );
    return;
  }

  // The event comes after the summary has written its status, so this is announced as an addition to it.
  const status = document.querySelector<HTMLElement>('[data-a11y-summary-status]');
  if (status !== null) {
    status.querySelector('[data-a11y-image-findings-status]')?.remove();
    const announcement = document.createElement('span');
    announcement.className = 'visually-hidden';
    announcement.dataset['a11yImageFindingsStatus'] = '';
    announcement.textContent = statusText(model);
    status.append(announcement);
  }
}

export function onScanFailed(detail: { pageUid?: number } | null | undefined): void {
  const container = detail === undefined || detail === null ? null : findContainer(detail.pageUid);
  if (container === null) {
    return;
  }
  if (rechecking) {
    // The list the editor sees is still the last good one, so it stays.
    rechecking = false;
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

/**
 * Fetches the image data of the page again. The summary does the work, it owns the scan result, and answers
 * with the same events as after the scan.
 */
export function onRecheck(container: HTMLElement): void {
  const button = recheckButton(container);
  if (rechecking || button === null || button.getAttribute('aria-disabled') === 'true') {
    return;
  }
  rechecking = true;
  container.setAttribute('aria-busy', 'true');
  setRecheckState(container, 'busy');
  announce(container, '');
  document.dispatchEvent(
    new CustomEvent('a11y-by-default:recheck-provider', {
      detail: { pageUid: Number(container.dataset['pageUid']), identifier: PROVIDER },
    }),
  );
}

function bindRecheck(): void {
  const container = document.querySelector<HTMLElement>(CONTAINER);
  if (container !== null) {
    recheckButton(container)?.addEventListener('click', () => onRecheck(container));
  }
}

document.addEventListener('a11y-by-default:scan-finished', (event) => onScanFinished((event as CustomEvent).detail));
document.addEventListener('a11y-by-default:scan-failed', (event) => onScanFailed((event as CustomEvent).detail));

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bindRecheck);
} else {
  bindRecheck();
}
