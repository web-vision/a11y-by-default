import { Html } from './Html';
import { Typo3Backend } from '../backend/Typo3Backend';

export class ContentElementEditLink {
  static build(contentElementUid: number, record?: { table: string; uid: number }): string {
    const moduleUrl = Typo3Backend.getRecordEditModuleUrl();
    if (moduleUrl === undefined || moduleUrl === '') {
      return '';
    }

    // A provider that always sends its holding record also sends plain content elements as tt_content
    // records, so those keep the content element label.
    const isContentElement = record === undefined || record.table === 'tt_content';
    // Table and uid of a provider record are validated when the issues are fetched.
    const [editTable, editUid] = record !== undefined ? [record.table, record.uid] : ['tt_content', contentElementUid];
    const label = Html.escape(
      isContentElement
        ? Typo3Backend.getLabel('module.results.editContentElement').replace('%s', String(editUid))
        : Typo3Backend.getLabel('module.results.editRecord'),
    );
    const linkClasses = 'btn btn-sm btn-default mb-2 d-inline-block';
    const editParameter = `edit[${editTable}][${editUid}]=edit`;
    const returnUrl = encodeURIComponent(window.location.href);
    const editHref = `${moduleUrl}&${editParameter}&module=web_a11y_by_default&returnUrl=${returnUrl}`;

    const contextualModuleUrl = Typo3Backend.getContextualEditModuleUrl();
    if (contextualModuleUrl !== undefined && contextualModuleUrl !== null && contextualModuleUrl !== '') {
      const contextualHref = `${contextualModuleUrl}&${editParameter}&module=web_a11y_by_default&returnUrl=${returnUrl}`;

      return `<typo3-backend-contextual-record-edit-trigger url="${Html.escape(contextualHref)}" edit-url="${Html.escape(editHref)}"
                 class="${linkClasses}">${label}</typo3-backend-contextual-record-edit-trigger>`;
    }

    return `<a href="${Html.escape(editHref)}"
                 class="${linkClasses}">${label}</a>`;
  }
}
