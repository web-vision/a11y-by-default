import { replaceProviderIssues } from '../../src/scan/replaceProviderIssues';
import type { AccessibilityIssue } from '../../src/types';

function issue(id: string): AccessibilityIssue {
  return { id, impact: 'serious', description: '', help: '', helpUrl: '', tags: [], nodes: [] };
}

describe('replaceProviderIssues', () => {
  it('swaps the issues of the provider and keeps those of the others', () => {
    const result = replaceProviderIssues(
      { issues: [issue('image-check/old'), issue('other/kept')], failed: [] },
      'image-check',
      { issues: [issue('image-check/new')], failed: [] },
    );

    expect(result.issues.map((entry) => entry.id)).toEqual(['other/kept', 'image-check/new']);
    expect(result.failed).toEqual([]);
  });

  it('drops the old issues of a provider that fails now and records the failure once', () => {
    const result = replaceProviderIssues(
      { issues: [issue('image-check/old')], failed: ['image-check', 'other'] },
      'image-check',
      { issues: [], failed: ['image-check'] },
    );

    expect(result.issues).toEqual([]);
    expect(result.failed).toEqual(['other', 'image-check']);
  });

  it('clears an earlier failure when the provider delivers again', () => {
    const result = replaceProviderIssues({ issues: [], failed: ['image-check'] }, 'image-check', {
      issues: [issue('image-check/new')],
      failed: [],
    });

    expect(result.failed).toEqual([]);
  });
});
