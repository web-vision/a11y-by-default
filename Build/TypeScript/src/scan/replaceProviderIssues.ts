import type { ProviderFetchResult } from './IssueProviderClient';

/**
 * Swaps what one provider delivered for a fresh fetch and leaves every other provider untouched. The issues of a
 * provider carry its identifier and a slash as prefix of their rule id (`image-check/missing-alt-text`), the same
 * convention the list of that provider relies on. A failed fetch drops the old issues too: keeping them would
 * show the numbers of a state that may not exist any more.
 */
export function replaceProviderIssues(
  previous: ProviderFetchResult,
  identifier: string,
  fetched: ProviderFetchResult,
): ProviderFetchResult {
  const prefix = `${identifier}/`;

  return {
    issues: [...previous.issues.filter((issue) => !issue.id.startsWith(prefix)), ...fetched.issues],
    failed: [...previous.failed.filter((failed) => failed !== identifier), ...fetched.failed],
  };
}
