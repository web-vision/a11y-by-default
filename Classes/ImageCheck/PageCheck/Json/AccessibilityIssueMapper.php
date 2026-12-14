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
 * @phpstan-type Display array{contentElement: string, item: string, contentType: string, fileName: string, message: string, languageUid: int, language: string, languageFlag: string, hidden: bool, editable: bool, referenceUid: int}
 * @phpstan-type Issue array{id: string, impact: string, description: string, help: string, helpUrl: string, tags: list<string>, nodes: list<array{html: string, target: list<string>, contentElementUid: int, dataAvailable: bool, record: array{table: string, uid: int}, imageCheck: Display}>}
 */
#[Autoconfigure(public: true)]
final class AccessibilityIssueMapper
{
    public const RULE_ID_PREFIX = 'image-check/';
    public const INCOMPLETE_ISSUE_ID = self::RULE_ID_PREFIX . 'incomplete';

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
     * @return list<Issue>
     */
    public function map(PageCheckReport $report, LanguageService $languageService, ?\Closure $mayEdit = null): array
    {
        $site = $this->site($report->pageId);
        $issues = [];
        foreach ($report->findings as $finding) {
            $severity = $finding->result->severity;
            if ($severity === CheckSeverity::OK) {
                continue;
            }
            $issues[] = $this->issue($finding, $severity, $site, $languageService, $mayEdit !== null && $mayEdit($finding->reference));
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
     * @return Issue
     */
    private function issue(PageCheckFinding $finding, CheckSeverity $severity, ?Site $site, LanguageService $languageService, bool $editable): array
    {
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
