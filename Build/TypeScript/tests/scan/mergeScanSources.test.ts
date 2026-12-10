import { mergeScanSources } from '../../src/scan/mergeScanSources';
import type { AccessibilityIssue, EngineResult } from '../../src/types';

function makeIssue(id: string): AccessibilityIssue {
  return { id, impact: 'serious', description: 'd', help: 'h', helpUrl: '', tags: [], nodes: [] };
}

function engineResult(): EngineResult {
  return {
    violations: [makeIssue('image-alt'), makeIssue('label')],
    incomplete: [makeIssue('color-contrast'), makeIssue('image-alt')],
    passes: [makeIssue('image-alt'), makeIssue('document-title')],
    url: 'https://example.test/',
  };
}

describe('mergeScanSources', () => {
  it('puts the own image issues behind the engine violations and the provider issues last', () => {
    const result = mergeScanSources(
      engineResult(),
      [makeIssue('a11y-img-alt-filename')],
      { issues: [makeIssue('vendor-rule')], failed: [] },
      {},
    );

    expect(result.violations.map((i) => i.id)).toEqual(['image-alt', 'label', 'a11y-img-alt-filename', 'vendor-rule']);
    expect(result.incomplete.map((i) => i.id)).toEqual(['color-contrast', 'image-alt']);
    expect(result.url).toBe('https://example.test/');
  });

  it('drops an own rule replaced by a provider that delivered', () => {
    const result = mergeScanSources(
      engineResult(),
      [makeIssue('a11y-img-alt-filename'), makeIssue('a11y-img-alt-too-short')],
      { issues: [], failed: [] },
      { 'a11y-img-alt-filename': 'vendor' },
    );

    expect(result.violations.map((i) => i.id)).toEqual(['image-alt', 'label', 'a11y-img-alt-too-short']);
  });

  it('keeps an own rule whose replacing provider failed', () => {
    const result = mergeScanSources(
      engineResult(),
      [makeIssue('a11y-img-alt-filename'), makeIssue('a11y-img-alt-too-short')],
      { issues: [], failed: ['broken'] },
      { 'a11y-img-alt-filename': 'vendor', 'a11y-img-alt-too-short': 'broken' },
    );

    expect(result.violations.map((i) => i.id)).toEqual(['image-alt', 'label', 'a11y-img-alt-too-short']);
  });

  it('keeps engine findings and provider issues that share a replaced rule id', () => {
    const result = mergeScanSources(
      engineResult(),
      [],
      { issues: [makeIssue('image-alt'), makeIssue('a11y-img-alt-filename')], failed: [] },
      { 'image-alt': 'vendor', 'a11y-img-alt-filename': 'vendor' },
    );

    expect(result.violations.map((i) => i.id)).toEqual(['image-alt', 'label', 'image-alt', 'a11y-img-alt-filename']);
    expect(result.incomplete.map((i) => i.id)).toEqual(['color-contrast', 'image-alt']);
    expect(result.passes.map((i) => i.id)).toEqual(['image-alt', 'document-title']);
  });

  it('passes the failed providers on', () => {
    const result = mergeScanSources(engineResult(), [], { issues: [], failed: ['vendor'] }, {});

    expect(result.failedProviders).toEqual(['vendor']);
  });
});
