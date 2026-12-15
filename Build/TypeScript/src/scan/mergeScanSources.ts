import type { ProviderFetchResult } from './IssueProviderClient';
import type { AccessibilityIssue, EngineResult, IssueNode, ScanResult } from '../types';

type ProviderNode = IssueNode & { imageCheck?: { fileName?: unknown } };

/**
 * The rules for an image without alt text, which the image data checks report from the stored data. axe reports both
 * as engine findings; with HTML CodeSniffer the decorative rule is an own check.
 */
const MISSING_ALT_TEXT_RULES = ['image-alt', 'a11y-img-alt-empty-not-decorative'];

/** The images the providers reported, as content element uid and stored file name. */
function reportedImages(issues: AccessibilityIssue[]): Set<string> {
  const images = new Set<string>();
  for (const node of issues.flatMap((issue) => issue.nodes) as ProviderNode[]) {
    const fileName = node.imageCheck?.fileName;
    if (node.contentElementUid !== undefined && typeof fileName === 'string' && fileName !== '') {
      images.add(`${node.contentElementUid}:${fileName}`);
    }
  }
  return images;
}

// A node of a replaced rule is only dropped when its stored texts carry the defect and a provider reported a finding
// for the same image, so the image is listed there. Any finding of the image counts, the rules of the two checks
// do not map onto each other. Images without a content element, template defects and images the provider did not
// report, e.g. because its heuristics are narrower or its report is incomplete, stay with the own rule.
function isReportedByProvider(node: IssueNode, reported: Set<string>): boolean {
  return (
    node.contentElementUid !== undefined &&
    node.dataAvailable === false &&
    node.fileName !== undefined &&
    reported.has(`${node.contentElementUid}:${node.fileName}`)
  );
}

function withoutProviderNodes(
  issues: AccessibilityIssue[],
  replaced: string[],
  reported: Set<string>,
): AccessibilityIssue[] {
  return issues.flatMap((issue) => {
    if (!replaced.includes(issue.id)) {
      return [issue];
    }
    const nodes = issue.nodes.filter((node) => !isReportedByProvider(node, reported));
    return nodes.length === 0 ? [] : [{ ...issue, nodes }];
  });
}

function withoutImagesMissingAltText(issues: AccessibilityIssue[], reported: Set<string>): AccessibilityIssue[] {
  return issues.flatMap((issue) => {
    if (!MISSING_ALT_TEXT_RULES.includes(issue.id)) {
      return [issue];
    }
    const nodes = issue.nodes.filter((node) => !isReportedByProvider(node, reported));
    if (nodes.length === issue.nodes.length) {
      return [issue];
    }
    return nodes.length === 0 ? [] : [{ ...issue, nodes }];
  });
}

// A replaced rule is only reduced when its provider delivered, so a failing provider never leaves the images
// unchecked. Replacements only reach the own image rules: engine findings and provider issues are kept even when
// they share a rule id. An image without alt text is the exception, as the scan and the image data report it
// whatever the replacements: the image data keeps the finding, with the file and the language of the reference.
export function mergeScanSources(
  engineResult: EngineResult,
  ownIssues: AccessibilityIssue[],
  provided: ProviderFetchResult,
  replacedRules: Record<string, string>,
): ScanResult {
  const replaced = Object.entries(replacedRules)
    .filter(([, providerIdentifier]) => !provided.failed.includes(providerIdentifier))
    .map(([ruleId]) => ruleId);
  const reported = reportedImages(provided.issues);

  return {
    ...engineResult,
    violations: [
      ...withoutImagesMissingAltText(engineResult.violations, reported),
      ...withoutProviderNodes(withoutImagesMissingAltText(ownIssues, reported), replaced, reported),
      ...provided.issues,
    ],
    failedProviders: provided.failed,
  };
}
