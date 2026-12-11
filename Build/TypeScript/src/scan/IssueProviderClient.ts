import type { AccessibilityIssue } from '../types';

export interface ProviderFetchResult {
  issues: AccessibilityIssue[];
  failed: string[];
}

const IMPACTS = ['minor', 'moderate', 'serious', 'critical'];

function isObject(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function isStringArray(value: unknown): boolean {
  return Array.isArray(value) && value.every((item) => typeof item === 'string');
}

function isRecordReference(value: unknown): boolean {
  return (
    isObject(value) &&
    typeof value['table'] === 'string' &&
    /^[a-z0-9_]+$/.test(value['table']) &&
    Number.isInteger(value['uid']) &&
    (value['uid'] as number) > 0
  );
}

function isIssueNode(node: unknown): boolean {
  return (
    isObject(node) &&
    typeof node['html'] === 'string' &&
    isStringArray(node['target']) &&
    (node['contentElementUid'] === undefined || typeof node['contentElementUid'] === 'number') &&
    (node['dataAvailable'] === undefined || typeof node['dataAvailable'] === 'boolean') &&
    (node['record'] === undefined || isRecordReference(node['record']))
  );
}

// The renderer escapes these values without guarding their type and links helpUrl,
// so anything it could choke on or that could inject a script link is rejected here.
function isIssue(entry: unknown): boolean {
  return (
    isObject(entry) &&
    typeof entry['id'] === 'string' &&
    typeof entry['impact'] === 'string' &&
    IMPACTS.includes(entry['impact']) &&
    typeof entry['description'] === 'string' &&
    typeof entry['help'] === 'string' &&
    typeof entry['helpUrl'] === 'string' &&
    (entry['helpUrl'] === '' || /^https?:\/\//.test(entry['helpUrl'])) &&
    isStringArray(entry['tags']) &&
    Array.isArray(entry['nodes']) &&
    entry['nodes'].every(isIssueNode)
  );
}

function isIssueList(body: unknown): body is AccessibilityIssue[] {
  return Array.isArray(body) && body.every(isIssue);
}

export class IssueProviderClient {
  async fetchAll(providers: Record<string, string>, timeoutMs = 15000): Promise<ProviderFetchResult> {
    const identifiers = Object.keys(providers);
    const outcomes = await Promise.all(
      identifiers.map((identifier) => this.fetchOne(providers[identifier] as string, timeoutMs)),
    );

    const result: ProviderFetchResult = { issues: [], failed: [] };
    outcomes.forEach((issues, index) => {
      if (issues === null) {
        result.failed.push(identifiers[index] as string);
      } else {
        result.issues.push(...issues);
      }
    });

    return result;
  }

  // A broken provider must never break the scan, so every failure collapses to null.
  private async fetchOne(url: string, timeoutMs: number): Promise<AccessibilityIssue[] | null> {
    const controller = new AbortController();
    const timer = window.setTimeout(() => controller.abort(), timeoutMs);
    try {
      const response = await fetch(url, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
        signal: controller.signal,
      });
      if (!response.ok) {
        return null;
      }
      const body: unknown = await response.json();

      return isIssueList(body) ? body : null;
    } catch {
      return null;
    } finally {
      window.clearTimeout(timer);
    }
  }
}
