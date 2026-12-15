export type ScanEngine = 'axe' | 'htmlcs';
export type Responsibility = 'editor' | 'developer' | 'unknown';

export interface ContentMetadataItem {
  uid: number;
  CType: string;
  colPos: number;
  header: string;
  bodytext: string;
}

export interface ClassificationRule {
  responsibility: Responsibility;
  hint: string;
  developerHint?: string;
  /** The rule judges the page as a whole, so its finding stays with the rule's responsibility. */
  pageLevel?: boolean;
}

export interface IssueNode {
  html: string;
  target: string[];
  failureSummary?: string;
  contentElementUid?: number;
  dataAvailable?: boolean;
  /** The stored file name of the content element image an image rule matched the node to. */
  fileName?: string;
  /** The node belongs to a content element whose markup the editor writes as raw HTML. */
  rawMarkup?: boolean;
  record?: { table: string; uid: number };
}

export interface HeadingFact {
  text: string;
  level: number | null;
}

export interface LinkFact {
  text: string;
  href: string;
}

export interface ImageFact {
  hasAltData: boolean;
  alternative: string;
  title: string;
  fileName: string;
  matchers: string[];
  isDecorative: boolean;
}

export interface TableFact {
  cellTexts: string[];
}

export interface ContentElementFacts {
  headings: HeadingFact[];
  links: LinkFact[];
  images: ImageFact[];
  tables: TableFact[];
  /** The stored values of the text fields the type of the content element shows. */
  markup?: string[];
  /** The content element outputs raw HTML, the element "Plain HTML". */
  rawMarkup?: boolean;
}

export type ContentFacts = Record<number, ContentElementFacts>;

export interface AccessibilityIssue {
  id: string;
  impact: string;
  description: string;
  help: string;
  helpUrl: string;
  tags: string[];
  nodes: IssueNode[];
  /**
   * A note of an issue provider for its own list, e.g. how many findings it left out. It is no finding: the
   * summary takes it out of the scan result before it counts, only the event listeners still get it.
   */
  note?: boolean;
  count?: number;
}

/**
 * A rendered image whose reference is marked as decorative. It is no finding: the module lists these images
 * so a reviewer can see at a glance whether one of them carries information.
 */
export interface DecorativeImage {
  contentElementUid: number;
  fileName: string;
  src: string;
}

export interface ScanResult {
  violations: AccessibilityIssue[];
  incomplete: AccessibilityIssue[];
  passes: AccessibilityIssue[];
  url: string;
  failedProviders: string[];
  decorativeImages?: DecorativeImage[];
}

export type EngineResult = Omit<ScanResult, 'failedProviders'>;

export interface Classification {
  responsibility: Responsibility;
  hint: string;
  contentElementUid?: number;
  record?: { table: string; uid: number };
}

/**
 * A finding of the scan that the classifier gives the editor, with its classification. The summary of the page
 * module classifies once and hands these to the lists in its details with the `scan-finished` event.
 */
export interface EditorFinding {
  issue: AccessibilityIssue;
  classification: Classification;
}

export interface ModuleSettings {
  pageUid: number;
  previewUri: string;
  contentMetadata: ContentMetadataItem[];
  contentFacts: ContentFacts;
  axeJsUrl: string;
  axeLocaleUrl: string;
  htmlcsJsUrl: string;
  htmlcsLanguage: string;
  classificationRules: Record<string, ClassificationRule>;
  issueProviders: Record<string, string>;
  replacedRules: Record<string, string>;
}
