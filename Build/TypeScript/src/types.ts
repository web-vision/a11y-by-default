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
}

export interface IssueNode {
  html: string;
  target: string[];
  failureSummary?: string;
  contentElementUid?: number;
  dataAvailable?: boolean;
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
}

export interface TableFact {
  cellTexts: string[];
}

export interface ContentElementFacts {
  headings: HeadingFact[];
  links: LinkFact[];
  images: ImageFact[];
  tables: TableFact[];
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
}

export interface ScanResult {
  violations: AccessibilityIssue[];
  incomplete: AccessibilityIssue[];
  passes: AccessibilityIssue[];
  url: string;
  failedProviders: string[];
}

export type EngineResult = Omit<ScanResult, 'failedProviders'>;

export interface Classification {
  responsibility: Responsibility;
  hint: string;
  contentElementUid?: number;
  record?: { table: string; uid: number };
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
