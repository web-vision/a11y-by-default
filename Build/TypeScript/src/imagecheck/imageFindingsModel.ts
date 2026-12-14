import { SEVERITY_LEVELS } from '../Severity';
import type { AccessibilityIssue, IssueNode, ScanResult } from '../types';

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
}

export interface ElementGroup {
  contentElementUid: number;
  contentElement: string;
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
  };
}

/**
 * Only the findings of the image data. The server has limited them to the languages the page module shows, so
 * there is nothing to filter here. Decorative images are no findings and never reach the scan result as
 * violations, so they count in neither list nor header.
 */
export function buildImageFindingsModel(result: ScanResult): ImageFindingsModel {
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

  const byElement = new Map<number, ElementGroup>();
  for (const finding of [...findings].sort((a, b) => severityRank(a.impact) - severityRank(b.impact))) {
    const group = byElement.get(finding.contentElementUid) ?? {
      contentElementUid: finding.contentElementUid,
      contentElement: finding.contentElement,
      findings: [],
    };
    group.findings.push(finding);
    byElement.set(finding.contentElementUid, group);
  }

  return {
    groups: [...byElement.values()],
    count: findings.length,
    severalLanguages: new Set(findings.map((finding) => finding.language)).size > 1,
    incomplete,
    otherLanguages,
    providerFailed: result.failedProviders.includes(PROVIDER_IDENTIFIER),
  };
}
