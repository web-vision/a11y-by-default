import './CodeViewer';
import { FilterController } from './filtering/FilterController';
import { ViewTabController } from './filtering/ViewTabController';
import { ResultsRenderer } from './rendering/ResultsRenderer';
import { StatusView } from './rendering/StatusView';
import { ScanRunner } from './scan/ScanRunner';
import { PreviewErrorResponse } from './scan/PreviewResponse';
import { ModuleSettingsReader } from './settings/ModuleSettingsReader';
import { Typo3Backend } from './backend/Typo3Backend';
import { ViolationClassifier } from './ViolationClassifier';
import type { AccessibilityIssue, ScanEngine, ScanResult } from './types';

const OTHER_LANGUAGES_ISSUE_ID = 'image-check/other-languages';

export class A11yModule {
  private readonly settingsReader = new ModuleSettingsReader();
  private readonly filterController = new FilterController();
  private readonly viewTabController = new ViewTabController(this.filterController);
  private readonly scanRunner = new ScanRunner();

  initialize(): void {
    const settings = this.settingsReader.read();
    if (settings === null || settings.pageUid === 0) {
      return;
    }

    const resultsContainer = document.getElementById('a11y-results');
    const scanButton = document.getElementById('a11y-scan-button');
    const engineSelect = document.getElementById('a11y-engine-select') as HTMLSelectElement | null;

    if (resultsContainer === null || scanButton === null) {
      return;
    }

    if (settings.previewUri === '') {
      StatusView.showError(resultsContainer, Typo3Backend.getLabel('module.error.noPreview'));
      return;
    }

    // The state of the scan as an attribute: the button is enabled before the first scan has started, so it does
    // not tell a finished scan from one that has not begun. The run counts up, so a second scan can be told apart.
    const app = document.getElementById('a11y-app');
    let scanRun = 0;
    const markScan = (state: 'running' | 'done' | 'failed'): void => {
      app?.setAttribute('data-scan-run', String(scanRun));
      app?.setAttribute('data-scan-state', state);
    };

    const executeScan = async (): Promise<void> => {
      const engine: ScanEngine = (engineSelect?.value ?? 'axe') as ScanEngine;
      scanButton.setAttribute('disabled', 'disabled');
      scanRun++;
      markScan('running');
      this.showOtherLanguages(null);
      StatusView.showLoading(resultsContainer);

      try {
        const result = await this.scanRunner.run(settings, engine);
        const classifier = new ViolationClassifier(settings.classificationRules);
        const visibleResult = this.takeOutNotes(result);
        new ResultsRenderer(classifier, this.filterController).render(resultsContainer, visibleResult);
        markScan('done');
        document.dispatchEvent(
          new CustomEvent('a11y-by-default:scan-finished', { detail: { pageUid: settings.pageUid, result } }),
        );
      } catch (error) {
        markScan('failed');
        this.showOtherLanguages(null);
        if (error instanceof PreviewErrorResponse) {
          StatusView.showError(
            resultsContainer,
            Typo3Backend.getLabel('module.error.previewStatus').replace('{0}', String(error.status)),
          );
        } else {
          StatusView.showError(
            resultsContainer,
            Typo3Backend.getLabel('module.error.scanFailed'),
            error instanceof Error ? error.message : '',
          );
        }
      } finally {
        scanButton.removeAttribute('disabled');
      }
    };

    this.filterController.bindSeverityToggles(resultsContainer);
    this.viewTabController.bind(resultsContainer);

    scanButton.addEventListener('click', executeScan);
    executeScan();
  }

  /**
   * The note of the image data provider tells how many findings are in other languages than the scanned one. It is
   * no finding: it is shown beside the list, not in it.
   */
  private takeOutNotes(result: ScanResult): ScanResult {
    const isNote = (issue: AccessibilityIssue): boolean => issue.note === true;
    const note = result.violations.find((issue) => issue.id === OTHER_LANGUAGES_ISSUE_ID);
    this.showOtherLanguages(note !== undefined && (note.count ?? 0) > 0 ? note.description : null);

    return { ...result, violations: result.violations.filter((issue) => !isNote(issue)) };
  }

  private showOtherLanguages(text: string | null): void {
    const element = document.getElementById('a11y-other-languages');
    if (element === null) {
      return;
    }
    element.textContent = text ?? '';
    element.hidden = text === null;
  }
}

export function initialize(): void {
  new A11yModule().initialize();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initialize);
} else {
  initialize();
}
