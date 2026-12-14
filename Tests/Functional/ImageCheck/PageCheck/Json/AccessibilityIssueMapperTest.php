<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\ImageCheck\PageCheck\Json;

use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\CollectedReference;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\FindingDescriber;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\Json\AccessibilityIssueMapper;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageCheckFinding;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageCheckReport;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class AccessibilityIssueMapperTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'a11y_by_default',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../../Fixtures/ImageCheck/Database/EditPermissionScenario.csv');
        $path = Environment::getConfigPath() . '/sites/testing/config.yaml';
        GeneralUtility::mkdir_deep(dirname($path));
        GeneralUtility::writeFile($path, <<<'YAML'
rootPageId: 1
base: 'http://localhost/'
languages:
  -
    title: English
    enabled: true
    languageId: 0
    base: /
    locale: en_US.UTF-8
    flag: us
  -
    title: German
    enabled: true
    languageId: 1
    base: /de/
    locale: de_DE.UTF-8
    flag: de
YAML, true);
    }

    private function languageService(): LanguageService
    {
        $languageService = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(1));
        $GLOBALS['LANG'] = $languageService;

        return $languageService;
    }

    private function finding(
        string $identifier,
        CheckSeverity $severity,
        int $languageUid = 0,
        string $table = 'tt_content',
        int $recordUid = 10,
        string $alt = 'Team',
        ?CheckResult $result = null,
        bool $hidden = false,
        string $fileName = 'dummy.jpg',
    ): PageCheckFinding {
        $file = $this->createMock(File::class);
        $file->method('getName')->willReturn($fileName);
        $fileReference = $this->createMock(FileReference::class);
        $fileReference->method('getOriginalFile')->willReturn($file);
        $fileReference->method('getAlternative')->willReturn($alt);

        return new PageCheckFinding(
            new CollectedReference($fileReference, 10, 'Teaser', 'Image', $languageUid, $hidden, $table, $recordUid, null),
            $result ?? new CheckResult($identifier, 1, 1, CheckScope::REFERENCE, $severity, 'm'),
        );
    }

    /**
     * @param list<PageCheckFinding> $findings
     * @return list<array<string, mixed>>
     */
    private function map(array $findings, ?LanguageService $languageService = null): array
    {
        return $this->get(AccessibilityIssueMapper::class)->map(
            new PageCheckReport(1, $findings, true, false),
            $languageService ?? $this->languageService(),
        );
    }

    #[Test]
    public function mapsErrorToSerious(): void
    {
        $issues = $this->map([$this->finding('missing-alt-text', CheckSeverity::ERROR)]);

        $this->assertCount(1, $issues);
        $this->assertSame('image-check/missing-alt-text', $issues[0]['id']);
        $this->assertSame('serious', $issues[0]['impact']);
        $this->assertSame('https://www.w3.org/WAI/tutorials/images/', $issues[0]['helpUrl']);
        $this->assertSame(['image-check'], $issues[0]['tags']);
        $this->assertSame('Image needs an alternative text or must be marked decorative', $issues[0]['help']);
    }

    #[Test]
    public function mapsWarningToModerate(): void
    {
        $issues = $this->map([$this->finding('redundant-alt-title', CheckSeverity::WARNING)]);

        $this->assertSame('moderate', $issues[0]['impact']);
    }

    #[Test]
    public function mapsInfoToMinor(): void
    {
        $issues = $this->map([$this->finding('file-name-convention', CheckSeverity::INFO)]);

        $this->assertCount(1, $issues);
        $this->assertSame('image-check/file-name-convention', $issues[0]['id']);
        $this->assertSame('minor', $issues[0]['impact']);
        $this->assertSame('Image file name should describe the image', $issues[0]['help']);
    }

    #[Test]
    public function fallsBackToDefaultHelpForUnknownChecks(): void
    {
        $issues = $this->map([$this->finding('custom-check', CheckSeverity::WARNING)]);

        $this->assertSame('Image needs editorial attention', $issues[0]['help']);
    }

    #[Test]
    public function usesPanelWordingAsDescription(): void
    {
        $finding = $this->finding('missing-alt-text', CheckSeverity::ERROR);
        $languageService = $this->languageService();

        $issues = $this->map([$finding], $languageService);

        $this->assertSame($this->get(FindingDescriber::class)->describe($finding->result, $languageService), $issues[0]['description']);
    }

    #[Test]
    public function appendsLanguageForTranslations(): void
    {
        $issues = $this->map([
            $this->finding('missing-alt-text', CheckSeverity::ERROR, 1),
            $this->finding('missing-alt-text', CheckSeverity::ERROR, -1),
        ]);

        $this->assertStringEndsWith(' (German)', $issues[0]['description']);
        $this->assertStringEndsWith(' (All languages)', $issues[1]['description']);
    }

    #[Test]
    public function namesLanguagesMissingFromTheSiteByTheirUid(): void
    {
        $issues = $this->map([$this->finding('missing-alt-text', CheckSeverity::ERROR, 5)]);

        $this->assertStringEndsWith(' (Language 5)', $issues[0]['description']);
    }

    #[Test]
    public function marksHiddenRecordsAfterTheLanguage(): void
    {
        $issues = $this->map([
            $this->finding('missing-alt-text', CheckSeverity::ERROR, 0, 'tt_content', 10, 'Team', null, true),
            $this->finding('missing-alt-text', CheckSeverity::ERROR, 1, 'tt_content', 10, 'Team', null, true),
            $this->finding('missing-alt-text', CheckSeverity::ERROR),
        ]);

        $this->assertStringEndsWith(' (hidden)', $issues[0]['description']);
        $this->assertStringEndsWith(' (German) (hidden)', $issues[1]['description']);
        $this->assertStringNotContainsString('(hidden)', $issues[2]['description']);
    }

    #[Test]
    public function marksFindingsToBeFixedInTheDefaultLanguageRecord(): void
    {
        $issues = $this->get(AccessibilityIssueMapper::class)->map(
            new PageCheckReport(1, [
                $this->finding('missing-alt-text', CheckSeverity::ERROR, recordUid: 11, hidden: true),
                $this->finding('missing-alt-text', CheckSeverity::ERROR, recordUid: 12),
            ], true, false),
            $this->languageService(),
            isFromDefaultLanguage: static fn(CollectedReference $reference): bool => $reference->recordUid === 11,
        );

        $this->assertStringEndsWith(
            ' (hidden) (Comes from the default language record, no visible translation exists. Fix it there.)',
            $issues[0]['description'],
        );
        $this->assertTrue($issues[0]['nodes'][0]['imageCheck']['fromDefaultLanguage']);
        $this->assertStringNotContainsString('default language record', $issues[1]['description']);
        $this->assertFalse($issues[1]['nodes'][0]['imageCheck']['fromDefaultLanguage']);
    }

    #[Test]
    public function pointsNodeAtHoldingRecord(): void
    {
        $issues = $this->map([$this->finding('missing-alt-text', CheckSeverity::ERROR, 0, 'tx_testinlineitems_item', 77)]);

        $node = $issues[0]['nodes'][0];
        $this->assertCount(1, $issues[0]['nodes']);
        $this->assertSame(['table' => 'tx_testinlineitems_item', 'uid' => 77], $node['record']);
        $this->assertSame(10, $node['contentElementUid']);
        $this->assertFalse($node['dataAvailable']);
        $this->assertSame([], $node['target']);
    }

    #[Test]
    public function carriesWhatThePanelShowsWithoutTheDescriptionSuffixes(): void
    {
        $finding = $this->finding('missing-alt-text', CheckSeverity::ERROR, 1, 'tt_content', 10, 'Team', null, true, 'team.jpg');
        $languageService = $this->languageService();

        $display = $this->map([$finding], $languageService)[0]['nodes'][0]['imageCheck'];

        $this->assertSame([
            'contentElement' => 'Teaser',
            'item' => '',
            'contentType' => 'Image',
            'fileName' => 'team.jpg',
            'message' => $this->get(FindingDescriber::class)->describe($finding->result, $languageService),
            'languageUid' => 1,
            'language' => 'German',
            'languageFlag' => 'flags-de',
            'hidden' => true,
            'fromDefaultLanguage' => false,
            'editable' => false,
            // The mocked reference has no uid.
            'referenceUid' => 0,
        ], $display);
    }

    #[Test]
    public function offersEditingOnlyWhereThePermissionAllowsIt(): void
    {
        $asked = [];
        $mayEdit = static function (CollectedReference $reference) use (&$asked): bool {
            $asked[] = $reference->recordUid;

            return $reference->recordUid === 11;
        };

        $issues = $this->get(AccessibilityIssueMapper::class)->map(
            new PageCheckReport(1, [
                $this->finding('missing-alt-text', CheckSeverity::ERROR, recordUid: 11),
                $this->finding('missing-alt-text', CheckSeverity::ERROR, recordUid: 12),
            ], true, false),
            $this->languageService(),
            $mayEdit,
        );

        $this->assertSame([11, 12], $asked);
        $this->assertTrue($issues[0]['nodes'][0]['imageCheck']['editable']);
        $this->assertFalse($issues[1]['nodes'][0]['imageCheck']['editable']);
    }

    #[Test]
    public function escapesAltTextInSnippet(): void
    {
        $issues = $this->map([$this->finding('redundant-alt-title', CheckSeverity::WARNING, 0, 'tt_content', 10, 'Haus "<script>"')]);

        $this->assertSame('<img src="dummy.jpg" alt="Haus &quot;&lt;script&gt;&quot;">', $issues[0]['nodes'][0]['html']);
    }

    #[Test]
    public function escapesFileNameInSnippet(): void
    {
        $issues = $this->map([$this->finding('missing-alt-text', CheckSeverity::ERROR, alt: '', fileName: 'a"<b>.jpg')]);

        $this->assertSame('<img src="a&quot;&lt;b&gt;.jpg" alt="">', $issues[0]['nodes'][0]['html']);
    }

    #[Test]
    public function skipsOkResults(): void
    {
        $issues = $this->map([
            $this->finding('missing-alt-text', CheckSeverity::OK),
            $this->finding('missing-alt-text', CheckSeverity::ERROR),
        ]);

        $this->assertCount(1, $issues);
    }

    #[Test]
    public function appendsIncompleteIssueWhenACheckFailed(): void
    {
        $issues = $this->get(AccessibilityIssueMapper::class)->map(
            new PageCheckReport(1, [], true, true),
            $this->languageService(),
        );

        $this->assertCount(1, $issues);
        $this->assertSame(AccessibilityIssueMapper::INCOMPLETE_ISSUE_ID, $issues[0]['id']);
        $this->assertSame('image-check/incomplete', $issues[0]['id']);
        $this->assertSame('moderate', $issues[0]['impact']);
        $this->assertSame('Some image checks could not run', $issues[0]['help']);
        $this->assertSame('https://www.w3.org/WAI/tutorials/images/', $issues[0]['helpUrl']);
        $this->assertSame(['image-check'], $issues[0]['tags']);
        $this->assertSame([], $issues[0]['nodes']);
        $this->assertStringContainsString('incomplete', $issues[0]['description']);
    }

    #[Test]
    public function addsNoIncompleteIssueToACompleteReport(): void
    {
        $issues = $this->map([$this->finding('missing-alt-text', CheckSeverity::ERROR)]);

        $this->assertCount(1, $issues);
        $this->assertNotSame(AccessibilityIssueMapper::INCOMPLETE_ISSUE_ID, $issues[0]['id']);
    }
}
