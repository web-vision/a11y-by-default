import {
  SEVERITY_LEVELS,
  isSeverity,
  severityBadgeClass,
  severityButtonClass,
  severityColor,
  severityPanelClass,
} from '../src/Severity';

describe('Severity', () => {
  it('lists the levels worst first', () => {
    expect(SEVERITY_LEVELS).toEqual(['critical', 'serious', 'moderate', 'minor']);
  });

  it.each([
    ['critical', 'text-bg-danger'],
    ['serious', 'a11y-severity-serious'],
    ['moderate', 'text-bg-warning'],
    ['minor', 'text-bg-secondary'],
  ])('maps %s to the badge class %s', (impact, badgeClass) => {
    expect(severityBadgeClass(impact)).toBe(badgeClass);
  });

  it.each([
    ['critical', 'panel-danger'],
    ['serious', 'a11y-severity-serious'],
    ['moderate', 'panel-warning'],
    ['minor', 'panel-secondary'],
  ])('maps %s to the panel class %s', (impact, panelClass) => {
    expect(severityPanelClass(impact)).toBe(panelClass);
  });

  it.each([
    ['critical', 'btn-danger'],
    ['serious', 'a11y-severity-serious'],
    ['moderate', 'btn-warning'],
    ['minor', 'btn-secondary'],
  ])('maps %s to the button class %s', (impact, buttonClass) => {
    expect(severityButtonClass(impact)).toBe(buttonClass);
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
