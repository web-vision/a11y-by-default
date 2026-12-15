import { Typo3Backend } from './backend/Typo3Backend';
import type { AccessibilityIssue, Classification, ClassificationRule } from './types';

export class ViolationClassifier {
  constructor(private readonly rules: Record<string, ClassificationRule>) {}

  classify(violation: AccessibilityIssue): Classification {
    const rule = this.rules[violation.id];
    // Whoever writes the markup of a raw HTML element answers for all of it, whatever the rule.
    const rawMarkup = rule?.pageLevel === true ? undefined : violation.nodes.find((node) => node.rawMarkup === true);
    if (rawMarkup?.contentElementUid !== undefined) {
      return {
        responsibility: 'editor',
        hint: Typo3Backend.getLabel('hint.raw-html'),
        contentElementUid: rawMarkup.contentElementUid,
        ...(rawMarkup.record !== undefined ? { record: rawMarkup.record } : {}),
      };
    }

    if (rule === undefined) {
      return { responsibility: 'unknown', hint: Typo3Backend.getLabel('hint.unclassified') };
    }

    if (rule.responsibility !== 'editor') {
      return { responsibility: 'developer', hint: rule.hint };
    }

    // A finding without nodes, or of a rule judging the whole page, cannot be attributed to a template, so the
    // rule's own responsibility decides (e.g. the image check's "incomplete" marker or a missing h1, which an
    // editor has to see).
    if (violation.nodes.length === 0 || rule.pageLevel === true) {
      return { responsibility: 'editor', hint: rule.hint };
    }

    const match = violation.nodes.find((node) => node.contentElementUid !== undefined);
    if (match?.contentElementUid === undefined || match.dataAvailable === true) {
      return { responsibility: 'developer', hint: rule.developerHint ?? rule.hint };
    }

    return {
      responsibility: 'editor',
      hint: rule.hint,
      contentElementUid: match.contentElementUid,
      ...(match.record !== undefined ? { record: match.record } : {}),
    };
  }
}
