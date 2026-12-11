import type { ProviderFetchResult } from './IssueProviderClient';
import type { AccessibilityIssue, EngineResult, ScanResult } from '../types';

// A replaced rule is only dropped when its provider delivered, so a failing provider
// never leaves the images unchecked. Replacements only reach the own image rules:
// engine findings and provider issues are kept even when they share a rule id.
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
      ...ownIssues.filter((issue) => !replaced.includes(issue.id)),
      ...provided.issues,
    ],
    failedProviders: provided.failed,
  };
}
