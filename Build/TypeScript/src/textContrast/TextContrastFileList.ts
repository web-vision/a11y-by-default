import { TextContrastUi } from './TextContrastUi';

const ui = new TextContrastUi();

// The "…" menu of the file list renders the action as a plain button; it opens the same dialog as the context menu.
document.addEventListener('click', (event) => {
  const button = (event.target as Element | null)?.closest<HTMLElement>('[data-a11y-text-contrast]');
  if (!button) {
    return;
  }
  event.preventDefault();
  void ui.openDialog(button.dataset.a11yTextContrast ?? '', button.dataset.fileName ?? '', button);
});
