import { SEVERITY_LEVELS } from '../Severity';
import type { AccessibilityIssue, EditorFinding, IssueNode, ScanResult } from '../types';

/** Same values as `AccessibilityIssueMapper` and `ImageCheckScanSettingsListener` in PHP. */
export const IMAGE_RULE_PREFIX = 'image-check/';
export const INCOMPLETE_ISSUE_ID = 'image-check/incomplete';
export const OTHER_LANGUAGES_ISSUE_ID = 'image-check/other-languages';
export const PROVIDER_IDENTIFIER = 'image-check';

/** What the list shows of a finding; `AccessibilityIssueMapper` puts it into `node.imageCheck`. */
interface ImageCheckDisplay {
  contentElement?: string;
  item?: string;
  fileName?: string;
  message?: string;
  language?: string;
  hidden?: boolean;
  fromDefaultLanguage?: boolean;
  editable?: boolean;
}

export interface ImageFinding {
  impact: string;
  message: string;
  fileName: string;
  language: string;
  hidden: boolean;
  /** A record of the default language the translation shows in its place, so the fix belongs there. */
  fromDefaultLanguage: boolean;
  editable: boolean;
  contentElementUid: number;
  contentElement: string;
  item: string;
  record: { table: string; uid: number } | undefined;
  /** What the editor should do; the classifier's hint for a finding of the scan, empty for the image data. */
  hint: string;
}

export interface ElementGroup {
  contentElementUid: number;
  contentElement: string;
  /** The findings of the page itself, which belong to no content element, e.g. a missing main heading. */
  page: boolean;
  findings: ImageFinding[];
}

export interface ImageFindingsModel {
  groups: ElementGroup[];
  count: number;
  /** Whether the findings are in more than one language; only then the list names the language of each. */
  severalLanguages: boolean;
  incomplete: boolean;
  /** Findings in languages the page module does not show; the server counts them, their texts never arrive. */
  otherLanguages: number;
  providerFailed: boolean;
}

function severityRank(impact: string): number {
  const rank = (SEVERITY_LEVELS as readonly string[]).indexOf(impact);
  return rank === -1 ? SEVERITY_LEVELS.length : rank;
}

function toFinding(issue: AccessibilityIssue, node: IssueNode): ImageFinding {
  const display = (node as IssueNode & { imageCheck?: ImageCheckDisplay }).imageCheck ?? {};
  return {
    impact: issue.impact,
    message: display.message ?? issue.description,
    fileName: display.fileName ?? '',
    language: display.language ?? '',
    hidden: display.hidden === true,
    fromDefaultLanguage: display.fromDefaultLanguage === true,
    editable: display.editable === true,
    contentElementUid: node.contentElementUid ?? 0,
    contentElement: display.contentElement ?? '',
    item: display.item ?? '',
    record: node.record,
    hint: '',
  };
}

/**
 * A finding of the rendered page goes to the content element the classifier matched it to, else to the page.
 * The page module shows that element, so it is offered for editing as in the Accessibility module.
 */
function toScanFinding({ issue, classification }: EditorFinding): ImageFinding {
  const contentElementUid = classification.contentElementUid ?? 0;
  return {
    impact: issue.impact,
    message: issue.help,
    fileName: '',
    language: '',
    hidden: false,
    fromDefaultLanguage: false,
    editable: contentElementUid > 0,
    contentElementUid,
    contentElement: '',
    item: '',
    record: classification.record,
    hint: classification.hint,
  };
}

function groupKey(finding: ImageFinding, page: boolean): string {
  return page ? 'page' : `element-${finding.contentElementUid}`;
}

/**
 * The findings the editor has to fix: those of the image data and those of the scan the classifier gives the
 * editor. The server has limited the image data to the languages the page module shows, so there is nothing to
 * filter here. Decorative images are no findings and never reach the scan result as violations, so they count in
 * neither list nor header.
 *
 * @param editorFindings the classified findings of the scan; those of the image data are taken from the result
 */
export function buildImageFindingsModel(result: ScanResult, editorFindings: EditorFinding[] = []): ImageFindingsModel {
  const findings: ImageFinding[] = [];
  let incomplete = false;
  let otherLanguages = 0;
  for (const issue of result.violations) {
    if (!issue.id.startsWith(IMAGE_RULE_PREFIX)) {
      continue;
    }
    if (issue.id === INCOMPLETE_ISSUE_ID) {
      incomplete = true;
      continue;
    }
    if (issue.id === OTHER_LANGUAGES_ISSUE_ID) {
      otherLanguages = Number.isInteger(issue.count) && (issue.count as number) > 0 ? (issue.count as number) : 0;
      continue;
    }
    findings.push(...issue.nodes.map((node) => toFinding(issue, node)));
  }
  const imageFindings = [...findings];
  const pageFindings = new Set<ImageFinding>();
  for (const editorFinding of editorFindings) {
    // The image data is in the result already, the summary hands it in only because the classifier gives it the
    // editor as well.
    if (editorFinding.issue.id.startsWith(IMAGE_RULE_PREFIX)) {
      continue;
    }
    const finding = toScanFinding(editorFinding);
    if (finding.contentElementUid <= 0) {
      pageFindings.add(finding);
    }
    findings.push(finding);
  }

  const byElement = new Map<string, ElementGroup>();
  for (const finding of [...findings].sort((a, b) => severityRank(a.impact) - severityRank(b.impact))) {
    const page = pageFindings.has(finding);
    const key = groupKey(finding, page);
    const group = byElement.get(key) ?? {
      contentElementUid: finding.contentElementUid,
      contentElement: '',
      page,
      findings: [],
    };
    // A finding of the scan does not know the name of its element, one of the image data does.
    if (group.contentElement === '') {
      group.contentElement = finding.contentElement;
    }
    group.findings.push(finding);
    byElement.set(key, group);
  }

  return {
    groups: [...byElement.values()],
    count: findings.length,
    severalLanguages: new Set(imageFindings.map((finding) => finding.language)).size > 1,
    incomplete,
    otherLanguages,
    providerFailed: result.failedProviders.includes(PROVIDER_IDENTIFIER),
  };
}
