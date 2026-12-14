import { DecorativeImagesRenderer } from './DecorativeImagesRenderer';
import { IssueCardRenderer } from './IssueCardRenderer';
import { IssueSectionRenderer } from './IssueSectionRenderer';
import { Html } from './Html';
import { Typo3Backend } from '../backend/Typo3Backend';
import type { FilterController } from '../filtering/FilterController';
import type { ViolationClassifier } from '../ViolationClassifier';
import type { ScanResult } from '../types';

export class ResultsRenderer {
  private readonly sectionRenderer: IssueSectionRenderer;

  constructor(
    classifier: ViolationClassifier,
    private readonly filterController: FilterController,
  ) {
    this.sectionRenderer = new IssueSectionRenderer(new IssueCardRenderer(classifier));
  }

  render(container: HTMLElement, result: ScanResult): void {
    const successCallout =
      result.violations.length === 0 && result.incomplete.length === 0 && result.failedProviders.length === 0
        ? `<div class="callout callout-success mb-4"><div class="callout-body"><p>${Typo3Backend.getLabel('module.results.empty')}</p></div></div>`
        : '';

    // Provider identifiers come from foreign extensions, so they are escaped;
    // the replacer function keeps `$` sequences in them from being interpreted.
    const failedProvidersCallout =
      result.failedProviders.length > 0
        ? `<div class="callout callout-info mb-4"><div class="callout-body"><p>${Typo3Backend.getLabel('module.results.providerFailed').replace('%s', () => Html.escape(result.failedProviders.join(', ')))}</p></div></div>`
        : '';

    const incompleteInfoCallout = `<div class="callout callout-info mb-3"><div class="callout-body"><p>${Typo3Backend.getLabel('module.results.incomplete.info')}</p></div></div>`;

    container.innerHTML = `
        ${failedProvidersCallout}
        ${successCallout}
        ${this.sectionRenderer.render(result.violations, 'a11y-violations-heading', Typo3Backend.getLabel('module.results.violations'), 'text-bg-danger', 'a11y-violations-count')}
        <hr class="my-4">
        ${this.sectionRenderer.render(result.incomplete, 'a11y-incomplete-heading', Typo3Backend.getLabel('module.results.incomplete'), 'text-bg-warning', 'a11y-incomplete-count', incompleteInfoCallout)}
        ${new DecorativeImagesRenderer().render(result.decorativeImages ?? [])}`;

    this.filterController.updateFilterCounts(container);
    this.filterController.applyFilters(container);
  }
}
