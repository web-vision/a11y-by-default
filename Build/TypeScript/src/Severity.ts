export const SEVERITY_LEVELS = ['critical', 'serious', 'moderate', 'minor'] as const;

export type Severity = (typeof SEVERITY_LEVELS)[number];

/**
 * Color per impact, red to grey: critical red, serious orange, moderate yellow, minor grey. The core has no
 * orange, so `serious` is the extension's own variant (`Resources/Public/Css/severity.css`, contrast
 * documented there). The badge, panel and button class of an impact are derived from it.
 *
 * Other places that carry severity colours: `FindingPresentation.php` (PHP counterpart) and the severity filter
 * buttons in `Resources/Private/Templates/A11y/Index.html`, which hard-code the button classes and must follow
 * this mapping.
 */
const SEVERITY_COLORS: Record<Severity, string> = {
  critical: 'danger',
  serious: 'a11y-severity-serious',
  moderate: 'warning',
  minor: 'secondary',
};

export function isSeverity(impact: string): impact is Severity {
  return (SEVERITY_LEVELS as readonly string[]).includes(impact);
}

export function severityColor(impact: string): string {
  return isSeverity(impact) ? SEVERITY_COLORS[impact] : 'secondary';
}

function isCustomColor(color: string): boolean {
  return color.startsWith('a11y-');
}

export function severityBadgeClass(impact: string): string {
  const color = severityColor(impact);
  return isCustomColor(color) ? color : `text-bg-${color}`;
}

export function severityPanelClass(impact: string): string {
  const color = severityColor(impact);
  return isCustomColor(color) ? color : `panel-${color}`;
}

export function severityButtonClass(impact: string): string {
  const color = severityColor(impact);
  return isCustomColor(color) ? color : `btn-${color}`;
}
