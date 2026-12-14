import { buildImageFindingsModel } from './imageFindingsModel';
import { renderImageFindings, renderScanFailed, statusText } from './imageFindingsView';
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
  if (container !== null) {
    fill(container, renderScanFailed());
  }
}

document.addEventListener('a11y-by-default:scan-finished', (event) => onScanFinished((event as CustomEvent).detail));
document.addEventListener('a11y-by-default:scan-failed', (event) => onScanFailed((event as CustomEvent).detail));
