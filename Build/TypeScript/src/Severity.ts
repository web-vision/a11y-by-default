export const SEVERITY_LEVELS = ['critical', 'serious', 'moderate', 'minor'] as const;

export type Severity = (typeof SEVERITY_LEVELS)[number];

/**
 * Bootstrap contextual color per impact; the badge class and the panel
 * variant of an impact are both derived from it.
 */
const SEVERITY_COLORS: Record<Severity, string> = {
  critical: 'danger',
  serious: 'warning',
  moderate: 'info',
  minor: 'secondary',
};

export function isSeverity(impact: string): impact is Severity {
  return (SEVERITY_LEVELS as readonly string[]).includes(impact);
}

export function severityColor(impact: string): string {
  return isSeverity(impact) ? SEVERITY_COLORS[impact] : 'secondary';
}

export function severityBadgeClass(impact: string): string {
  return `text-bg-${severityColor(impact)}`;
}

export function severityPanelClass(impact: string): string {
  return `panel-${severityColor(impact)}`;
}
