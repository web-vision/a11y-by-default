import { Typo3Backend } from '../backend/Typo3Backend';
import { ContentElementEditLink } from '../rendering/ContentElementEditLink';
import { Html } from '../rendering/Html';
import { severityBadgeClass } from '../Severity';
import type { ElementGroup, ImageFinding, ImageFindingsModel } from './imageFindingsModel';

const lll = (key: string): string => Typo3Backend.getLabel(key);

// Colour is never the only carrier of the severity: the badge names it and has an icon.
function severityIcon(impact: string): string {
  return impact === 'minor' ? 'status-dialog-information' : 'status-dialog-warning';
}

function renderFinding(finding: ImageFinding): string {
  const editLink = finding.editable ? ContentElementEditLink.build(finding.contentElementUid, finding.record) : '';
  const hidden = finding.hidden ? ` (${Html.escape(lll('panel.hidden'))})` : '';
  const file =
    finding.fileName !== ''
      ? `<span class="text-body-secondary small d-block">${Html.escape(lll('list.file').replace('%s', () => finding.fileName))}</span>`
      : '';

  return `<li class="d-flex gap-2 align-items-start flex-wrap mb-2">
      <span class="badge ${severityBadgeClass(finding.impact)}"><typo3-backend-icon identifier="${severityIcon(finding.impact)}" size="small" aria-hidden="true"></typo3-backend-icon> ${Html.escape(lll(`module.filters.severity.${finding.impact}`))}</span>
      <span class="flex-grow-1">${Html.escape(finding.message)}${hidden}${file}</span>
      ${editLink}
    </li>`;
}

function renderGroup(group: ElementGroup): string {
  const first = group.findings[0];
  const title =
    group.contentElementUid > 0 && group.contentElement !== ''
      ? lll('list.element').replace('%s', () => group.contentElement)
      : lll('list.element.other');
  const item = first !== undefined && first.item !== '' ? ` – ${first.item}` : '';

  return `<li class="mb-3">
      <h4 class="h6">${Html.escape(title)}${Html.escape(item)}</h4>
      <ul class="list-unstyled mb-0">${group.findings.map(renderFinding).join('')}</ul>
    </li>`;
}

/**
 * The failure notices come first: a list that hides them next to some findings would make the page look
 * better than it is.
 */
export function renderImageFindings(model: ImageFindingsModel): string {
  const notices: string[] = [];
  if (model.providerFailed) {
    notices.push(lll('list.loadFailed'));
  }
  if (model.incomplete) {
    notices.push(lll('panel.incomplete'));
  }
  const noticeHtml = notices.map((text) => `<p class="text-danger fw-bold">${Html.escape(text)}</p>`).join('');
  const empty =
    model.count === 0 && notices.length === 0 ? `<p class="mb-0">${Html.escape(lll('list.empty'))}</p>` : '';
  const list =
    model.groups.length > 0 ? `<ul class="list-unstyled mb-0">${model.groups.map(renderGroup).join('')}</ul>` : '';

  return noticeHtml + empty + list;
}

export function renderScanFailed(): string {
  return `<p class="text-danger fw-bold mb-0">${Html.escape(lll('list.scanFailed'))}</p>`;
}

/**
 * Said in the status region of the summary, which the screen reader already follows.
 */
export function statusText(model: ImageFindingsModel): string {
  return lll('list.status').replace('%d', String(model.count));
}
