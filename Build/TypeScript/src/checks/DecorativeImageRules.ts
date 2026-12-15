import type { ContentFactsIndex } from '../ContentFacts';
import { matchImageSource, type ImageMatch } from '../matchers/ImageMatcher';
import type { AccessibilityIssue, DecorativeImage, IssueNode } from '../types';
import { buildSelector } from './buildSelector';
import type { LabelResolver } from './ImageRulesCheck';

export const DECORATIVE_IGNORED_RULE_ID = 'a11y-img-decorative-ignored';
export const ALT_EMPTY_NOT_DECORATIVE_RULE_ID = 'a11y-img-alt-empty-not-decorative';
export const DECORATIVE_IMAGE_RULE_IDS: readonly string[] = [
  DECORATIVE_IGNORED_RULE_ID,
  ALT_EMPTY_NOT_DECORATIVE_RULE_ID,
];

const HELP_URL = 'https://www.w3.org/WAI/tutorials/images/decorative/';
const DECORATIVE_ROLES = ['presentation', 'none'];

export interface DecorativeImageVerdict {
  ruleId: string;
  /** True when the stored data cannot explain the finding, so it is a template matter. */
  dataAvailable: boolean;
}

export interface DecorativeRuleDescription {
  impact: 'serious';
  description: string;
  help: string;
  helpUrl: string;
  tags: string[];
}

interface AxeCheckSpec {
  id: string;
  evaluate: (node: Element) => boolean;
  metadata: { impact: string; messages: { pass: string; fail: string; incomplete: string } };
}

interface AxeRuleSpec {
  id: string;
  selector: string;
  any: string[];
  tags: string[];
  metadata: { description: string; help: string; helpUrl: string };
}

export interface AxeDecorativeConfiguration {
  checks: AxeCheckSpec[];
  rules: AxeRuleSpec[];
}

export function isDecorativeImageRule(ruleId: string): boolean {
  return DECORATIVE_IMAGE_RULE_IDS.includes(ruleId);
}

export function describeDecorativeRule(ruleId: string, resolveLabel: LabelResolver): DecorativeRuleDescription {
  return {
    impact: 'serious',
    description: resolveLabel(`rule.${ruleId}.description`),
    help: resolveLabel(`rule.${ruleId}.help`),
    helpUrl: HELP_URL,
    tags: ['best-practice'],
  };
}

function hasEmptyAlt(img: Element): boolean {
  const alt = img.getAttribute('alt');
  return alt !== null && alt.trim() === '';
}

function hasPresentationRole(img: Element): boolean {
  return DECORATIVE_ROLES.includes((img.getAttribute('role') ?? '').trim().toLowerCase());
}

/**
 * The single place that decides what a decorative flag means for a rendered image (the four built-in image
 * rules skip flagged images). Used by the axe custom rules and by the HTML CodeSniffer path alike.
 *
 * Flagged and rendered with a text: the template ignores the flag, a developer matter.
 * Not flagged and rendered with an empty alt: axe and HTML CodeSniffer both take that as decorative and stay
 * silent, so the editor has to hear about it. With stored alt text the template discarded it: a developer matter.
 * An image without a match carries no flag; without any alt attribute axe image-alt reports it as before.
 */
export function evaluateDecorativeImage(img: Element, match: ImageMatch | undefined): DecorativeImageVerdict | null {
  if (match === undefined) {
    return null;
  }

  if (match.isDecorative) {
    return hasEmptyAlt(img) || hasPresentationRole(img)
      ? null
      : { ruleId: DECORATIVE_IGNORED_RULE_ID, dataAvailable: true };
  }

  if (!hasEmptyAlt(img)) {
    return null;
  }

  return { ruleId: ALT_EMPTY_NOT_DECORATIVE_RULE_ID, dataAvailable: match.hasAltData || match.decorativeConflict };
}

export function evaluateImageElement(img: Element, index: ContentFactsIndex): DecorativeImageVerdict | null {
  return evaluateDecorativeImage(img, matchImageSource(img.getAttribute('src') ?? '', index));
}

/**
 * The same rules as axe custom rules, for axe.configure({ checks, rules }). A check returns true when the
 * image passes.
 */
export function buildAxeDecorativeConfiguration(
  index: ContentFactsIndex,
  resolveLabel: LabelResolver,
): AxeDecorativeConfiguration {
  const checks: AxeCheckSpec[] = [];
  const rules: AxeRuleSpec[] = [];

  for (const ruleId of DECORATIVE_IMAGE_RULE_IDS) {
    const description = describeDecorativeRule(ruleId, resolveLabel);
    const checkId = `${ruleId}-check`;

    checks.push({
      id: checkId,
      evaluate: (node: Element): boolean => evaluateImageElement(node, index)?.ruleId !== ruleId,
      metadata: { impact: description.impact, messages: { pass: '', fail: description.help, incomplete: '' } },
    });
    rules.push({
      id: ruleId,
      selector: 'img',
      any: [checkId],
      tags: description.tags,
      metadata: { description: description.description, help: description.help, helpUrl: description.helpUrl },
    });
  }

  return { checks, rules };
}

/**
 * HTML CodeSniffer has no custom rules, so the module runs as an own check after the engine, like
 * ImageRulesCheck.
 */
export class DecorativeImageCheck {
  constructor(private readonly resolveLabel: LabelResolver) {}

  run(document: Document, index: ContentFactsIndex): AccessibilityIssue[] {
    const issues: AccessibilityIssue[] = [];

    document.querySelectorAll('img').forEach((img) => {
      const match = matchImageSource(img.getAttribute('src') ?? '', index);
      const verdict = evaluateDecorativeImage(img, match);
      if (verdict === null || match === undefined) {
        return;
      }

      const node: IssueNode = {
        html: img.outerHTML,
        target: [buildSelector(img)],
        contentElementUid: match.contentElementUid,
        dataAvailable: verdict.dataAvailable,
        fileName: match.fileName,
      };
      issues.push({ id: verdict.ruleId, ...describeDecorativeRule(verdict.ruleId, this.resolveLabel), nodes: [node] });
    });

    return issues;
  }
}

/**
 * The rendered images whose reference is marked as decorative, once per image file.
 */
export function collectDecorativeImages(document: Document, index: ContentFactsIndex): DecorativeImage[] {
  const images: DecorativeImage[] = [];
  const seen = new Set<string>();

  document.querySelectorAll('img').forEach((img) => {
    const match = matchImageSource(img.getAttribute('src') ?? '', index);
    const src = img.currentSrc !== '' ? img.currentSrc : img.src;
    if (match === undefined || !match.isDecorative || src === '' || seen.has(src)) {
      return;
    }

    seen.add(src);
    images.push({ contentElementUid: match.contentElementUid, fileName: match.fileName, src });
  });

  return images;
}
