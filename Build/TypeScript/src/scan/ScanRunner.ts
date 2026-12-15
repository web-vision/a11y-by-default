import { Typo3Backend } from '../backend/Typo3Backend';
import { collectDecorativeImages, DecorativeImageCheck } from '../checks/DecorativeImageRules';
import { ImageRulesCheck } from '../checks/ImageRulesCheck';
import { buildContentFactsIndex } from '../ContentFacts';
import { AxeEngine } from '../engines/AxeEngine';
import { HtmlCsEngine } from '../engines/HtmlCsEngine';
import { IssueProviderClient } from './IssueProviderClient';
import { mergeScanSources } from './mergeScanSources';
import { assertPreviewAnswered } from './PreviewResponse';
import { removeCorePreviewNotice } from './removeCorePreviewNotice';
import type { ModuleSettings, ScanEngine, ScanResult } from '../types';

export class ScanRunner {
  async run(settings: ModuleSettings, engine: ScanEngine): Promise<ScanResult> {
    const iframe = document.createElement('iframe');
    iframe.src = settings.previewUri;
    iframe.style.cssText = 'position:absolute;width:1px;height:1px;left:-9999px;top:-9999px;';
    iframe.setAttribute('aria-hidden', 'true');
    iframe.setAttribute('tabindex', '-1');
    iframe.title = Typo3Backend.getLabel('module.scanPreviewTitle');

    document.body.appendChild(iframe);
    const providerFetch = new IssueProviderClient().fetchAll(settings.issueProviders);

    try {
      await this.waitForLoad(iframe);
      assertPreviewAnswered(iframe);
      if (iframe.contentDocument !== null) {
        removeCorePreviewNotice(iframe.contentDocument);
      }

      const contentFactsIndex = buildContentFactsIndex(settings.contentFacts);
      const scanEngine =
        engine === 'axe'
          ? new AxeEngine(iframe, settings.axeJsUrl, contentFactsIndex, settings.axeLocaleUrl)
          : new HtmlCsEngine(iframe, settings.htmlcsJsUrl, contentFactsIndex, settings.htmlcsLanguage);

      const result = await scanEngine.run();
      const iframeDocument = iframe.contentDocument;
      const resolveLabel = (key: string): string => Typo3Backend.getLabel(key);
      const ownIssues =
        iframeDocument !== null ? new ImageRulesCheck(resolveLabel).run(iframeDocument, contentFactsIndex) : [];
      // axe carries the decorative rules itself (AxeEngine); HTML CodeSniffer has no custom rules.
      if (engine === 'htmlcs' && iframeDocument !== null) {
        ownIssues.push(...new DecorativeImageCheck(resolveLabel).run(iframeDocument, contentFactsIndex));
      }
      const provided = await providerFetch;
      const decorativeImages =
        iframeDocument !== null ? collectDecorativeImages(iframeDocument, contentFactsIndex) : [];

      return { ...mergeScanSources(result, ownIssues, provided, settings.replacedRules), decorativeImages };
    } finally {
      iframe.remove();
    }
  }

  private waitForLoad(iframe: HTMLIFrameElement): Promise<void> {
    return new Promise<void>((resolve, reject) => {
      const timeout = window.setTimeout(() => reject(new Error('Iframe load timeout after 30s')), 30000);
      iframe.addEventListener(
        'load',
        () => {
          window.clearTimeout(timeout);
          resolve();
        },
        { once: true },
      );
      iframe.addEventListener(
        'error',
        () => {
          window.clearTimeout(timeout);
          reject(new Error('Iframe failed to load'));
        },
        { once: true },
      );
    });
  }
}
