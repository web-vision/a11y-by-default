import { EMPTY_CONTENT_FACTS_INDEX, type ContentFactsIndex } from '../ContentFacts';
import { resolveContentMatch } from '../matchers';
import type { AccessibilityIssue, EngineResult, IssueNode } from '../types';

interface AxeNode {
  html: string;
  target: string[];
  failureSummary?: string;
}

interface AxeResult {
  id: string;
  impact: string | null;
  description: string;
  help: string;
  helpUrl: string;
  tags: string[];
  nodes: AxeNode[];
}

interface AxeResults {
  violations: AxeResult[];
  incomplete: AxeResult[];
  passes: AxeResult[];
  url: string;
}

interface AxeRunOptions {
  preload: { assets: string[] };
  rules: Record<string, { enabled: boolean }>;
}

interface AxeWindow extends Window {
  axe?: {
    configure(spec: { locale: unknown }): void;
    run(context: Document, options?: AxeRunOptions): Promise<AxeResults>;
  };
}

/**
 * axe-core preloads the CSSOM of every stylesheet on the page (fetching cross-origin
 * ones via XHR) purely to feed the experimental "css-orientation-lock" rule. In the
 * backend preview iframe this generates a flood of failed CSS requests for
 * third-party/CDN stylesheets we have no CORS control over, so both the preload and
 * the rule are disabled here.
 */
const AXE_RUN_OPTIONS: AxeRunOptions = {
  preload: { assets: ['media'] },
  rules: { 'css-orientation-lock': { enabled: false } },
};

export class AxeEngine {
  constructor(
    private readonly iframe: HTMLIFrameElement,
    private readonly axeJsUrl: string,
    private readonly contentFactsIndex: ContentFactsIndex = EMPTY_CONTENT_FACTS_INDEX,
    private readonly localeUrl = '',
  ) {}

  async run(): Promise<EngineResult> {
    await this.injectScript(this.axeJsUrl);
    await this.applyLocale();
    const results = await this.executeAxe();

    return {
      violations: this.normalizeResults(results.violations),
      incomplete: this.normalizeResults(results.incomplete),
      passes: this.normalizeResults(results.passes),
      url: results.url,
    };
  }

  private injectScript(src: string): Promise<void> {
    return new Promise((resolve, reject) => {
      const iframeDocument = this.iframe.contentDocument;
      if (iframeDocument === null) {
        reject(new Error('Cannot access iframe document'));
        return;
      }

      const script = iframeDocument.createElement('script');
      script.src = src;
      script.onload = () => resolve();
      script.onerror = () => reject(new Error(`Failed to load script: ${src}`));
      iframeDocument.head.appendChild(script);
    });
  }

  // axe-core reports in English unless a locale is configured before the run.
  // A missing or mismatching locale file must not break the scan, so any
  // failure here keeps the built-in English messages.
  private async applyLocale(): Promise<void> {
    const axe = (this.iframe.contentWindow as AxeWindow | null)?.axe;
    if (this.localeUrl === '' || axe === undefined) {
      return;
    }

    try {
      const response = await fetch(this.localeUrl);
      if (response.ok) {
        axe.configure({ locale: await response.json() });
      }
    } catch {
      // Keep the English messages.
    }
  }

  private async executeAxe(): Promise<AxeResults> {
    const iframeWindow = this.iframe.contentWindow as AxeWindow | null;
    if (iframeWindow?.axe === undefined) {
      throw new Error('axe-core not available in iframe');
    }

    return iframeWindow.axe.run(iframeWindow.document, AXE_RUN_OPTIONS);
  }

  private normalizeResults(results: AxeResult[]): AccessibilityIssue[] {
    return results.map((result): AccessibilityIssue => ({
      id: result.id,
      impact: result.impact ?? 'minor',
      description: result.description,
      help: result.help,
      helpUrl: result.helpUrl,
      tags: result.tags,
      nodes: result.nodes.map((node): IssueNode => this.normalizeNode(result.id, node)),
    }));
  }

  private normalizeNode(ruleId: string, node: AxeNode): IssueNode {
    const element = this.resolveElement(node.target);
    const match = resolveContentMatch(ruleId, element, this.contentFactsIndex);

    return {
      html: node.html,
      target: node.target,
      ...(node.failureSummary !== undefined ? { failureSummary: node.failureSummary } : {}),
      ...match,
    };
  }

  private resolveElement(target: string[]): Element | null {
    const selector = target[target.length - 1];
    if (selector === undefined) {
      return null;
    }

    try {
      return this.iframe.contentDocument?.querySelector(selector) ?? null;
    } catch {
      return null;
    }
  }
}
