import { TextContrastUi } from './TextContrastUi';

const ui = new TextContrastUi();

/**
 * Callback module of the context menu entry. The file list does not load the label file into TYPO3.lang, so the
 * dialog title and the labels come with the entry as data attributes, and the error messages come translated from the
 * server.
 */
class TextContrastContextMenuActions {
  public checkTextContrast(_table: string, _uid: number, dataset: DOMStringMap): void {
    ui.useLabels({
      'textContrast.button.close': dataset.labelClose ?? '',
      'textContrast.button.busy': dataset.labelBusy ?? '',
      'textContrast.status.working': dataset.labelWorking ?? '',
      'textContrast.status.done': dataset.labelDone ?? '',
      'textContrast.error.unknown': dataset.labelError ?? '',
    });
    void ui.openDialog(dataset.fileUid ?? '', dataset.dialogTitle ?? '');
  }
}

export default new TextContrastContextMenuActions();
