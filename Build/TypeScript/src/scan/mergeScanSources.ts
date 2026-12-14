import type { ProviderFetchResult } from './IssueProviderClient';
import type { AccessibilityIssue, EngineResult, IssueNode, ScanResult } from '../types';

type ProviderNode = IssueNode & { imageCheck?: { fileName?: unknown } };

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
function withoutProviderNodes(
  issues: AccessibilityIssue[],
  replaced: string[],
  reported: Set<string>,
): AccessibilityIssue[] {
  const isReported = (node: IssueNode): boolean =>
    node.contentElementUid !== undefined &&
    node.dataAvailable === false &&
    node.fileName !== undefined &&
    reported.has(`${node.contentElementUid}:${node.fileName}`);

  return issues.flatMap((issue) => {
    if (!replaced.includes(issue.id)) {
      return [issue];
    }
    const nodes = issue.nodes.filter((node) => !isReported(node));
    return nodes.length === 0 ? [] : [{ ...issue, nodes }];
  });
}

// A replaced rule is only reduced when its provider delivered, so a failing provider never leaves the images
// unchecked. Replacements only reach the own image rules: engine findings and provider issues are kept even when
// they share a rule id.
export function mergeScanSources(
  engineResult: EngineResult,
  ownIssues: AccessibilityIssue[],
  provided: ProviderFetchResult,
  replacedRules: Record<string, string>,
): ScanResult {
  const replaced = Object.entries(replacedRules)
    .filter(([, providerIdentifier]) => !provided.failed.includes(providerIdentifier))
    .map(([ruleId]) => ruleId);

  return {
    ...engineResult,
    violations: [
      ...engineResult.violations,
      ...withoutProviderNodes(ownIssues, replaced, reportedImages(provided.issues)),
      ...provided.issues,
    ],
    failedProviders: provided.failed,
  };
}
