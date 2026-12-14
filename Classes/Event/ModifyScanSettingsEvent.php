<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Event;

use FGTCLB\A11yByDefault\Exception\InvalidScanSettingException;
use Psr\Http\Message\ServerRequestInterface;

final class ModifyScanSettingsEvent
{
    /**
     * The rule ids of Build/TypeScript/src/checks/ImageRulesCheck.ts; keep both in sync.
     */
    public const REPLACEABLE_RULES = [
        'a11y-redundant-img-title',
        'a11y-img-alt-too-short',
        'a11y-img-alt-redundant-prefix',
        'a11y-img-alt-filename',
    ];

    /** @var array<string, string> */
    private array $issueProviders = [];

    /** @var array<string, array{responsibility: string, hint: string, developerHint?: string}> */
    private array $classificationRules = [];

    /** @var array<string, string> */
    private array $replacedRules = [];

    /**
     * @param int|null $language the one language the scan covers, where the caller scans one language of several
     * @param list<int> $languagesInView the languages the view shows next to each other, the scanned one among them
     */
    public function __construct(
        private readonly int $pageUid,
        private readonly ServerRequestInterface $request,
        private readonly ?int $language = null,
        private readonly array $languagesInView = [],
    ) {}

    public function getPageUid(): int
    {
        return $this->pageUid;
    }

    public function getRequest(): ServerRequestInterface
    {
        return $this->request;
    }

    /**
     * The language the scan is limited to: the language of the column in the language comparison view of the page
     * module, where every column has a scan of its own. A provider then delivers the issues of this language and
     * of records in "all languages" (-1) only.
     *
     * @return int|null null where the scan follows the language selection of the backend view as a whole
     */
    public function getLanguage(): ?int
    {
        return $this->language;
    }

    /**
     * The languages of all scans the view shows next to each other; empty without {@see self::getLanguage()}.
     *
     * @return list<int>
     */
    public function getLanguagesInView(): array
    {
        return $this->languagesInView;
    }

    public function addIssueProvider(string $identifier, string $url): void
    {
        $this->issueProviders[$identifier] = $url;
    }

    /**
     * @return array<string, string>
     */
    public function getIssueProviders(): array
    {
        return $this->issueProviders;
    }

    /**
     * @throws InvalidScanSettingException if the responsibility is neither "editor" nor "developer"
     */
    public function addClassificationRule(
        string $ruleId,
        string $responsibility,
        string $hint,
        ?string $developerHint = null,
    ): void {
        if (!in_array($responsibility, ['editor', 'developer'], true)) {
            throw new InvalidScanSettingException(
                sprintf('Responsibility must be "editor" or "developer", "%s" given.', $responsibility),
                1797005237,
            );
        }

        $rule = ['responsibility' => $responsibility, 'hint' => $hint];
        if ($developerHint !== null) {
            $rule['developerHint'] = $developerHint;
        }
        $this->classificationRules[$ruleId] = $rule;
    }

    /**
     * @return array<string, array{responsibility: string, hint: string, developerHint?: string}>
     */
    public function getClassificationRules(): array
    {
        return $this->classificationRules;
    }

    /**
     * The provider takes over the findings of the rule on images of content
     * elements whose stored texts carry the defect (nodes with a
     * `contentElementUid` and `dataAvailable: false`) and for which it reports
     * a finding of its own: a node with the same `contentElementUid` and the
     * file name of the image in `imageCheck.fileName`. Findings on other images
     * stay with the rule, and nothing is dropped when the provider did not
     * deliver its issues, so a failing provider never leaves the images
     * unchecked.
     *
     * @throws InvalidScanSettingException if the rule is not one of REPLACEABLE_RULES
     */
    public function replaceRule(string $ruleId, string $providerIdentifier): void
    {
        if (!in_array($ruleId, self::REPLACEABLE_RULES, true)) {
            throw new InvalidScanSettingException(
                sprintf('Only the rules %s can be replaced, "%s" given.', implode(', ', self::REPLACEABLE_RULES), $ruleId),
                1797005238,
            );
        }

        $this->replacedRules[$ruleId] = $providerIdentifier;
    }

    /**
     * @return array<string, string> rule id => provider identifier
     */
    public function getReplacedRules(): array
    {
        return $this->replacedRules;
    }
}
