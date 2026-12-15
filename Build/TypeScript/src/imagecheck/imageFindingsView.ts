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

function renderFinding(finding: ImageFinding, showLanguage: boolean): string {
  const editLink = finding.editable ? ContentElementEditLink.build(finding.contentElementUid, finding.record) : '';
  const hidden = finding.hidden ? ` (${Html.escape(lll('panel.hidden'))})` : '';
  const fromDefaultLanguage = finding.fromDefaultLanguage ? ` (${Html.escape(lll('panel.fromDefaultLanguage'))})` : '';
  const file =
    finding.fileName !== ''
      ? `<span class="text-body-secondary small d-block">${Html.escape(lll('list.file').replace('%s', () => finding.fileName))}</span>`
      : '';
  const language =
    showLanguage && finding.language !== ''
      ? `<span class="text-body-secondary small d-block">${Html.escape(lll('list.language').replace('%s', () => finding.language))}</span>`
      : '';

  const hint =
    finding.hint !== '' ? `<span class="text-body-secondary small d-block">${Html.escape(finding.hint)}</span>` : '';

  return `<li class="d-flex gap-2 align-items-start flex-wrap mb-2">
      <span class="badge ${severityBadgeClass(finding.impact)}"><typo3-backend-icon identifier="${severityIcon(finding.impact)}" size="small" aria-hidden="true"></typo3-backend-icon> ${Html.escape(lll(`module.filters.severity.${finding.impact}`))}</span>
      <span class="flex-grow-1">${Html.escape(finding.message)}${hidden}${fromDefaultLanguage}${hint}${file}${language}</span>
      ${editLink}
    </li>`;
}

function groupTitle(group: ElementGroup): string {
  if (group.page) {
    return lll('list.page');
  }
  if (group.contentElementUid <= 0) {
    return lll('list.element.other');
  }
  return group.contentElement !== ''
    ? lll('list.element').replace('%s', () => group.contentElement)
    : lll('list.element.uid').replace('%d', String(group.contentElementUid));
}

function renderGroup(group: ElementGroup, showLanguage: boolean, headingLevel: number): string {
  const withItem = group.findings.find((finding) => finding.item !== '');
  const title = groupTitle(group);
  const item = withItem !== undefined ? ` – ${withItem.item}` : '';

  return `<li class="mb-3">
      <h${headingLevel} class="h6">${Html.escape(title)}${Html.escape(item)}</h${headingLevel}>
      <ul class="list-unstyled mb-0">${group.findings.map((finding) => renderFinding(finding, showLanguage)).join('')}</ul>
    </li>`;
}

/**
 * The failure notices come first: a list that hides them next to some findings would make the page look
 * better than it is.
 *
 * @param groupHeadingLevel the level below the heading of the list, which is deeper in a language column
 */
export function renderImageFindings(model: ImageFindingsModel, groupHeadingLevel = 3): string {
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
    model.groups.length > 0
      ? `<ul class="list-unstyled mb-0">${model.groups.map((group) => renderGroup(group, model.severalLanguages, groupHeadingLevel)).join('')}</ul>`
      : '';

  return noticeHtml + empty + list;
}

/**
 * What the footer says about the findings the list leaves out because they are in other languages than the page
 * module shows; empty when there are none.
 */
export function otherLanguagesText(model: ImageFindingsModel): string {
  if (model.otherLanguages <= 0) {
    return '';
  }
  return model.otherLanguages === 1
    ? lll('list.otherLanguages.one')
    : lll('list.otherLanguages.many').replace('%d', String(model.otherLanguages));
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

/**
 * The collapsed notice below a content element in the page layout: a count with the severity badges as
 * disclosure button, the findings of the element in the list it opens. The callout has one colour whatever the
 * findings are, the severity is carried by the badges alone. The list has no heading, so the heading levels of
 * the summaries stay as they are.
 */
export function renderElementHint(group: ElementGroup, expanded: boolean): string {
  const id = `a11y-element-hint-list-${group.contentElementUid}`;
  const count = group.findings.length;
  const title = count === 1 ? lll('elementHint.one') : lll('elementHint.many').replace('%d', String(count));
  const counts = new Map<string, number>();
  for (const finding of group.findings) {
    counts.set(finding.impact, (counts.get(finding.impact) ?? 0) + 1);
  }
  const badges = [...counts.entries()]
    .map(
      ([impact, number]) =>
        `<span class="badge ${severityBadgeClass(impact)}">${number}&times; ${Html.escape(lll(`module.filters.severity.${impact}`))}</span>`,
    )
    .join(' ');

  return `<div class="callout callout-warning d-block mt-2 mb-0" data-a11y-element-hint="${group.contentElementUid}">
      <button type="button" class="btn btn-sm btn-default d-inline-flex align-items-center gap-2 flex-wrap text-start" aria-expanded="${expanded ? 'true' : 'false'}" aria-controls="${id}" data-a11y-element-hint-toggle>
        <typo3-backend-icon identifier="${expanded ? 'actions-chevron-up' : 'actions-chevron-down'}" size="small" aria-hidden="true"></typo3-backend-icon>
        <strong>${Html.escape(title)}</strong>
        <span class="d-inline-flex gap-1 flex-wrap">${badges}</span>
      </button>
      <ul id="${id}" class="list-unstyled mt-2 mb-0"${expanded ? '' : ' hidden'}>${group.findings.map((finding) => renderFinding(finding, false)).join('')}</ul>
    </div>`;
}
