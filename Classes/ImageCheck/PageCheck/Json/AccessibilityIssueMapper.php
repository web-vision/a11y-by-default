<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck\Json;

use FGTCLB\A11yByDefault\ImageCheck\CheckLabelResolver;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\ImageCheckLabels;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\CollectedReference;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\FindingDescriber;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\LanguageLabelResolver;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageCheckFinding;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageCheckReport;
use FGTCLB\A11yByDefault\PageCheck\FindingPresentation;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Maps a page report to the issue shape of the page scan, as plain arrays.
 *
 * Each node also carries an `imageCheck` entry with what the finding list shows of a finding. The scan validates
 * only the keys it knows and passes the node on unchanged, so the list reads the same data whether it fetched it
 * itself or got it back with the scan result.
 *
 * @phpstan-type Display array{contentElement: string, item: string, contentType: string, fileName: string, message: string, languageUid: int, language: string, languageFlag: string, hidden: bool, fromDefaultLanguage: bool, editable: bool, referenceUid: int}
 * @phpstan-type Issue array{id: string, impact: string, description: string, help: string, helpUrl: string, tags: list<string>, nodes: list<array{html: string, target: list<string>, contentElementUid: int, dataAvailable: bool, record: array{table: string, uid: int}, imageCheck: Display}>}
 */
#[Autoconfigure(public: true)]
final class AccessibilityIssueMapper
{
    public const RULE_ID_PREFIX = 'image-check/';
    public const INCOMPLETE_ISSUE_ID = self::RULE_ID_PREFIX . 'incomplete';
    public const OTHER_LANGUAGES_ISSUE_ID = self::RULE_ID_PREFIX . 'other-languages';

    private const HELP_URL = 'https://www.w3.org/WAI/tutorials/images/';
    private const TAG = 'image-check';

    public function __construct(
        private readonly FindingDescriber $describer,
        private readonly CheckLabelResolver $labelResolver,
        private readonly LanguageLabelResolver $languageLabelResolver,
        private readonly SiteFinder $siteFinder,
    ) {}

    /**
     * @param (\Closure(CollectedReference): bool)|null $mayEdit without it, no finding offers an edit button
     * @param (\Closure(CollectedReference): bool)|null $isFromDefaultLanguage the findings of default language
     *        records a translation shows in their place, marked as to be fixed there
     * @return list<Issue>
     */
    public function map(
        PageCheckReport $report,
        LanguageService $languageService,
        ?\Closure $mayEdit = null,
        ?\Closure $isFromDefaultLanguage = null,
    ): array {
        $site = $this->site($report->pageId);
        $issues = [];
        foreach ($report->findings as $finding) {
            if ($finding->result->severity === CheckSeverity::OK) {
                continue;
            }
            $issues[] = $this->issue(
                $finding,
                $site,
                $languageService,
                $mayEdit !== null && $mayEdit($finding->reference),
                $isFromDefaultLanguage !== null && $isFromDefaultLanguage($finding->reference),
            );
        }

        // A failed check yields no finding, so without this marker an incomplete report would look as clean as a
        // complete one.
        if ($report->incomplete) {
            $issues[] = [
                'id' => self::INCOMPLETE_ISSUE_ID,
                'impact' => 'moderate',
                'description' => $this->label($languageService, 'panel.incomplete'),
                'help' => $this->label($languageService, 'issue.help.incomplete'),
                'helpUrl' => self::HELP_URL,
                'tags' => [self::TAG],
                'nodes' => [],
            ];
        }

        return $issues;
    }

    /**
     * The findings that map() turns into issues, without the marker of an incomplete report.
     */
    public function countIssues(PageCheckReport $report): int
    {
        return count(array_filter(
            $report->findings,
            static fn(PageCheckFinding $finding): bool => $finding->result->severity !== CheckSeverity::OK,
        ));
    }

    /**
     * A marker without nodes that tells the page module summary how many findings the list leaves out because
     * they are in other languages than the page module shows. It is no finding itself: the summary takes it out
     * of the scan result before it counts (`note`), and shows its `count` in the footer of the list.
     *
     * @return array{id: string, impact: string, description: string, help: string, helpUrl: string, tags: list<string>, nodes: list<never>, note: true, count: int}
     */
    public function otherLanguagesIssue(int $count, LanguageService $languageService): array
    {
        $description = sprintf(
            $this->label($languageService, $count === 1 ? 'list.otherLanguages.one' : 'list.otherLanguages.many'),
            $count,
        );

        return [
            'id' => self::OTHER_LANGUAGES_ISSUE_ID,
            'impact' => 'minor',
            'description' => $description,
            'help' => $description,
            'helpUrl' => '',
            'tags' => [self::TAG],
            'nodes' => [],
            'note' => true,
            'count' => $count,
        ];
    }

    /**
     * @return Issue
     */
    private function issue(PageCheckFinding $finding, ?Site $site, LanguageService $languageService, bool $editable, bool $fromDefaultLanguage): array
    {
        $severity = $finding->result->severity;
        $reference = $finding->reference;
        $identifier = $finding->result->checkIdentifier;
        $fileName = $reference->fileReference->getOriginalFile()->getName();
        $message = $this->describer->describe($finding->result, $languageService);
        $language = $this->languageLabelResolver->label($reference->languageUid, $site, $languageService);

        $description = $message;
        if ($reference->languageUid !== 0) {
            $description .= ' (' . $language . ')';
        }
        if ($reference->hidden) {
            $description .= ' (' . $this->label($languageService, 'panel.hidden') . ')';
        }
        if ($fromDefaultLanguage) {
            $description .= ' (' . $this->label($languageService, 'panel.fromDefaultLanguage') . ')';
        }

        $help = $this->labelResolver->label($languageService, $identifier, 'issue.help.' . $identifier);

        return [
            'id' => self::RULE_ID_PREFIX . $identifier,
            'impact' => FindingPresentation::forCheckSeverity($severity->value)['impact'],
            'description' => $description,
            'help' => $help !== '' ? $help : $this->label($languageService, 'issue.help.default'),
            'helpUrl' => self::HELP_URL,
            'tags' => [self::TAG],
            'nodes' => [[
                'html' => sprintf(
                    '<img src="%s" alt="%s">',
                    htmlspecialchars($fileName, ENT_QUOTES | ENT_SUBSTITUTE),
                    htmlspecialchars($reference->fileReference->getAlternative(), ENT_QUOTES | ENT_SUBSTITUTE),
                ),
                'target' => [],
                'contentElementUid' => $reference->contentElementUid,
                'dataAvailable' => false,
                'record' => ['table' => $reference->recordTable, 'uid' => $reference->recordUid],
                'imageCheck' => [
                    'contentElement' => $reference->contentElementTitle,
                    'item' => $reference->itemTitle ?? '',
                    'contentType' => $reference->contentElementType,
                    'fileName' => $fileName,
                    'message' => $message,
                    'languageUid' => $reference->languageUid,
                    'language' => $language,
                    'languageFlag' => $this->languageLabelResolver->flag($reference->languageUid, $site),
                    'hidden' => $reference->hidden,
                    'fromDefaultLanguage' => $fromDefaultLanguage,
                    'editable' => $editable,
                    // Lets the edit form of the content element open this image.
                    'referenceUid' => (int)$reference->fileReference->getUid(),
                ],
            ]],
        ];
    }

    private function label(LanguageService $languageService, string $key): string
    {
        return $languageService->sL(ImageCheckLabels::FILE . $key);
    }

    private function site(int $pageId): ?Site
    {
        try {
            return $this->siteFinder->getSiteByPageId($pageId);
        } catch (SiteNotFoundException) {
            return null;
        }
    }
}
