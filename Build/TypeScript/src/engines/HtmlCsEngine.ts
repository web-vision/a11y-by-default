import { EMPTY_CONTENT_FACTS_INDEX, type ContentFactsIndex } from '../ContentFacts';
import { resolveContentMatch } from '../matchers';
import type { AccessibilityIssue, EngineResult, IssueNode } from '../types';

interface HtmlCsMessage {
  code: string;
  type: number;
  msg: string;
  element: Element;
}

interface HtmlCsWindow extends Window {
  HTMLCS?: {
    process(
      standard: string,
      document: Document,
      callback: () => void,
      failCallback?: () => void,
      language?: string,
    ): void;
    getMessages(): HtmlCsMessage[];
    ERROR: number;
    WARNING: number;
    NOTICE: number;
  };
  translation?: Record<string, Record<string, string>>;
}

export class HtmlCsEngine {
  private static readonly STANDARD = 'WCAG2AA';

  constructor(
    private readonly iframe: HTMLIFrameElement,
    private readonly htmlcsJsUrl: string,
    private readonly contentFactsIndex: ContentFactsIndex = EMPTY_CONTENT_FACTS_INDEX,
    private readonly language = 'en',
  ) {}

  async run(): Promise<EngineResult> {
    await this.injectScript(this.htmlcsJsUrl);
    const messages = await this.executeHtmlCs();
    const violations = this.normalizeMessages(messages, 1);
    const incomplete = this.normalizeMessages(messages, 2);
    const passes: AccessibilityIssue[] = [];

    return { violations, incomplete, passes, url: this.iframe.src };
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
      script.onerror = () => reject(new Error(`Failed to load HTMLCS: ${src}`));
      iframeDocument.head.appendChild(script);
    });
  }

  private executeHtmlCs(): Promise<HtmlCsMessage[]> {
    return new Promise((resolve, reject) => {
      const iframeWindow = this.iframe.contentWindow as HtmlCsWindow | null;
      if (iframeWindow?.HTMLCS === undefined) {
        reject(new Error('HTML CodeSniffer not available in iframe'));
        return;
      }

      const onDone = (): void => {
        const messages = (iframeWindow as HtmlCsWindow).HTMLCS?.getMessages() ?? [];
        resolve(messages);
      };

      // HTMLCS only invokes the completion callback if `callback instanceof Function`
      // is true, checked against its own realm's Function constructor. A callback
      // created in the parent window fails that check silently (no error, no
      // console output), so the scan hangs forever. Building the callback with the
      // iframe's own Function constructor makes it pass that check.
      const callback = (iframeWindow as unknown as { Function: FunctionConstructor }).Function(
        'cb',
        'return function () { cb(); };',
      )(onDone) as () => void;

      HtmlCsEngine.completeTranslation(iframeWindow, this.language);
      // HTMLCS ignores a language it ships no translation for and stays English.
      iframeWindow.HTMLCS.process(HtmlCsEngine.STANDARD, iframeWindow.document, callback, undefined, this.language);
    });
  }

  // The bundled translations are partial: a missing key makes HTMLCS return undefined as message text, which
  // breaks rendering and, for some sniffs, HTMLCS itself. Missing keys fall back to the English text.
  private static completeTranslation(iframeWindow: HtmlCsWindow, language: string): void {
    const english = iframeWindow.translation?.['en'];
    const target = iframeWindow.translation?.[language];
    if (english === undefined || target === undefined || target === english) {
      return;
    }

    for (const [key, text] of Object.entries(english)) {
      target[key] ??= text;
    }
  }

  private normalizeMessages(messages: HtmlCsMessage[], type: number): AccessibilityIssue[] {
    return messages
      .filter((msg) => msg.type === type)
      .map((msg): AccessibilityIssue => ({
        id: msg.code,
        impact: type === 1 ? 'serious' : 'moderate',
        description: msg.msg,
        help: msg.msg,
        helpUrl: `https://squizlabs.github.io/HTML_CodeSniffer/Standards/WCAG2/`,
        tags: ['wcag2aa'],
        nodes: [
          {
            html: msg.element.outerHTML ?? '',
            target: [msg.element.tagName.toLowerCase()],
            ...resolveContentMatch(msg.code, msg.element, this.contentFactsIndex),
          },
        ] satisfies IssueNode[],
      }));
  }
}
