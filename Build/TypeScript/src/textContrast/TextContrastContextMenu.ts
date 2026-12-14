import { TextContrastUi } from './TextContrastUi';

const ui = new TextContrastUi();

/**
 * Callback module of the context menu entry. The file list does not load the label file into TYPO3.lang, so the
 * dialog title comes with the entry and the error messages come translated from the server.
 */
class TextContrastContextMenuActions {
  public checkTextContrast(_table: string, _uid: number, dataset: DOMStringMap): void {
    void ui.openDialog(dataset.fileUid ?? '', dataset.dialogTitle ?? '');
  }
}

export default new TextContrastContextMenuActions();
