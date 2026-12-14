/**
 * Builds an absolute child-combinator selector for an element, used where an own check has no axe target.
 */
export function buildSelector(element: Element): string {
  const parts: string[] = [];
  let current: Element | null = element;
  while (current !== null && current.parentElement !== null) {
    const tag = current.tagName.toLowerCase();
    const siblings = Array.from(current.parentElement.children);
    parts.unshift(`${tag}:nth-child(${siblings.indexOf(current) + 1})`);
    current = current.parentElement;
  }
  return ['html', ...parts].join(' > ');
}
