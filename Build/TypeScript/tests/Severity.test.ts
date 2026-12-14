import { SEVERITY_LEVELS, isSeverity, severityBadgeClass, severityColor, severityPanelClass } from '../src/Severity';

describe('Severity', () => {
  it('lists the levels worst first', () => {
    expect(SEVERITY_LEVELS).toEqual(['critical', 'serious', 'moderate', 'minor']);
  });

  it.each([
    ['critical', 'text-bg-danger'],
    ['serious', 'text-bg-warning'],
    ['moderate', 'text-bg-info'],
    ['minor', 'text-bg-secondary'],
  ])('maps %s to the badge class %s', (impact, badgeClass) => {
    expect(severityBadgeClass(impact)).toBe(badgeClass);
  });

  it.each([
    ['critical', 'panel-danger'],
    ['serious', 'panel-warning'],
    ['moderate', 'panel-info'],
    ['minor', 'panel-secondary'],
  ])('maps %s to the panel class %s', (impact, panelClass) => {
    expect(severityPanelClass(impact)).toBe(panelClass);
  });

  it('falls back to secondary for an unknown impact', () => {
    expect(severityColor('unknown')).toBe('secondary');
    expect(severityBadgeClass('')).toBe('text-bg-secondary');
  });

  it('recognises known levels only', () => {
    expect(isSeverity('serious')).toBe(true);
    expect(isSeverity('toString')).toBe(false);
  });
});
