<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Controller;

use FGTCLB\A11yByDefault\Controller\PageIssuesController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageIssuesControllerTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'a11y_by_default',
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Extensions/test_inline_items',
    ];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/ImageCheck/Images/dummy.jpg' => 'fileadmin/dummy.jpg',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/ImageCheck/Database/PageReportScenario.csv');
    }

    /**
     * The real backend bootstrap sets $GLOBALS['LANG'], which BackendUtility helpers
     * used by the collector rely on; a functional test has to do that itself.
     */
    private function setUpBackendUserWithLanguage(int $uid): BackendUserAuthentication
    {
        $backendUser = $this->setUpBackendUser($uid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        return $backendUser;
    }

    private function request(int|string|null $pageId): ServerRequest
    {
        return (new ServerRequest())->withQueryParams($pageId === null ? [] : ['id' => $pageId]);
    }

    #[Test]
    public function returnsIssuesAsJson(): void
    {
        $this->setUpBackendUserWithLanguage(1);

        $response = $this->get(PageIssuesController::class)->issuesAction($this->request(1));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringStartsWith('application/json', $response->getHeaderLine('Content-Type'));
        $issues = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsList($issues);
        $this->assertSame(['image-check/missing-alt-text'], array_column($issues, 'id'));
        $this->assertSame('serious', $issues[0]['impact']);
        $this->assertCount(1, $issues[0]['nodes']);
        $this->assertSame(1, $issues[0]['nodes'][0]['contentElementUid']);
        $this->assertSame(['table' => 'tt_content', 'uid' => 1], $issues[0]['nodes'][0]['record']);
        // The controller must hand the edit permission to the mapper, which
        // otherwise marks no finding as editable.
        $this->assertTrue($issues[0]['nodes'][0]['imageCheck']['editable']);
    }

    #[Test]
    public function listsTheFindingsOfTheWorkspaceTheUserWorksIn(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/ImageCheck/Database/PageReportWorkspaceScenario.csv');
        $backendUser = $this->setUpBackendUserWithLanguage(1);

        // Content element 70 with its image exists in workspace 1 only.
        $live = $this->issues(['id' => 7]);
        $backendUser->workspace = 1;
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect(1));
        $draft = $this->issues(['id' => 7]);

        $this->assertSame([], $live);
        $this->assertSame(['image-check/missing-alt-text'], array_column($draft, 'id'));
        $this->assertSame(70, $draft[0]['nodes'][0]['contentElementUid']);
    }

    #[Test]
    public function limitsTheListToTheRequestedContentElement(): void
    {
        $this->setUpBackendUserWithLanguage(1);

        $ofElement = $this->issues(['id' => 1, 'element' => '1']);
        $ofOtherElement = $this->issues(['id' => 1, 'element' => '999']);

        $this->assertSame(['image-check/missing-alt-text'], array_column($ofElement, 'id'));
        $this->assertSame(1, $ofElement[0]['nodes'][0]['imageCheck']['referenceUid']);
        $this->assertSame([], $ofOtherElement);
    }

    #[Test]
    public function leavesOutTheOtherElementsOfThePageAndItsTranslations(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/ImageCheck/Database/PageIssuesLanguageScenario.csv');
        $this->setUpBackendUserWithLanguage(1);

        // 61 translates 60 and has a uid of its own, as its edit form has.
        $this->assertSame([60], $this->referenceUidsOfIssues(['id' => 6, 'element' => '60']));
        $this->assertSame([61], $this->referenceUidsOfIssues(['id' => 6, 'element' => '61']));
    }

    #[Test]
    public function keepsTheImagesOfItsInlineItemsByTheirContentElement(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/ImageCheck/Database/PageIssuesElementScenario.csv');
        $this->setUpBackendUserWithLanguage(1);

        // Slide 91 of carousel 90 shares its uid with teaser 91: only the
        // content element decides, not the record holding the image.
        $ofCarousel = $this->issues(['id' => 9, 'element' => '90']);
        $this->assertSame([90], $this->referenceUidsOf($ofCarousel));
        $this->assertSame(['table' => 'tx_testinlineitems_item', 'uid' => 91], $ofCarousel[0]['nodes'][0]['record']);
        $this->assertSame([91], $this->referenceUidsOfIssues(['id' => 9, 'element' => '91']));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidElements(): array
    {
        return [
            'zero' => ['0'],
            'negative' => ['-1'],
            'not a number' => ['abc'],
            'number with suffix' => ['12abc'],
            'empty' => [''],
            'array' => [['1']],
        ];
    }

    #[Test]
    #[DataProvider('invalidElements')]
    public function returns400ForAnInvalidElement(mixed $element): void
    {
        $this->setUpBackendUserWithLanguage(1);

        $response = $this->get(PageIssuesController::class)->issuesAction((new ServerRequest())->withQueryParams(['id' => 1, 'element' => $element]));

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame('{"error":"invalid-element"}', (string)$response->getBody());
    }

    /**
     * @param array<string, int|string> $queryParams
     * @return list<int>
     */
    private function referenceUidsOfIssues(array $queryParams): array
    {
        return $this->referenceUidsOf($this->issues($queryParams));
    }

    /**
     * @param list<array<string, mixed>> $issues
     * @return list<int>
     */
    private function referenceUidsOf(array $issues): array
    {
        $uids = [];
        foreach ($issues as $issue) {
            foreach ($issue['nodes'] as $node) {
                $uids[] = $node['imageCheck']['referenceUid'];
            }
        }
        sort($uids);

        return $uids;
    }

    /**
     * @param array<string, int|string> $queryParams
     * @return list<array<string, mixed>>
     */
    private function issues(array $queryParams): array
    {
        $response = $this->get(PageIssuesController::class)->issuesAction((new ServerRequest())->withQueryParams($queryParams));

        return json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    #[Test]
    public function returns400WithoutPageId(): void
    {
        $this->setUpBackendUserWithLanguage(1);

        $response = $this->get(PageIssuesController::class)->issuesAction($this->request(null));

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame('{"error":"missing-page-id"}', (string)$response->getBody());
    }

    /**
     * @return array<string, array{int|string}>
     */
    public static function invalidPageIds(): array
    {
        return [
            'zero' => [0],
            'negative' => [-5],
            'not a number' => ['abc'],
        ];
    }

    #[Test]
    #[DataProvider('invalidPageIds')]
    public function returns400ForInvalidPageId(int|string $pageId): void
    {
        $this->setUpBackendUserWithLanguage(1);

        $response = $this->get(PageIssuesController::class)->issuesAction($this->request($pageId));

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame('{"error":"missing-page-id"}', (string)$response->getBody());
    }

    #[Test]
    public function returns403WithoutPageAccess(): void
    {
        $this->setUpBackendUserWithLanguage(2);

        $response = $this->get(PageIssuesController::class)->issuesAction($this->request(2));

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('{"error":"forbidden"}', (string)$response->getBody());
    }

    #[Test]
    public function returns403ForPageInMountWithoutReadPermission(): void
    {
        $this->setUpBackendUserWithLanguage(2);

        $response = $this->get(PageIssuesController::class)->issuesAction($this->request(8));

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('{"error":"forbidden"}', (string)$response->getBody());
    }

    #[Test]
    public function returns403WithoutTheModuleAccessEvenForAReadablePage(): void
    {
        $this->setUpBackendUserWithLanguage(4);

        $response = $this->get(PageIssuesController::class)->issuesAction($this->request(1));

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('{"error":"forbidden"}', (string)$response->getBody());
    }

    #[Test]
    public function returns200ForAnEditorWithTheModuleAccessOfTheGroup(): void
    {
        $this->setUpBackendUserWithLanguage(2);

        $response = $this->get(PageIssuesController::class)->issuesAction($this->request(1));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['image-check/missing-alt-text'], array_column($this->issues(['id' => 1]), 'id'));
    }

    #[Test]
    public function returns403ForNonExistentPageEvenForAdmins(): void
    {
        $this->setUpBackendUserWithLanguage(1);

        $response = $this->get(PageIssuesController::class)->issuesAction($this->request(999));

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('{"error":"forbidden"}', (string)$response->getBody());
    }

    #[Test]
    public function listsFindingsOfAllLanguagesForUnrestrictedUsers(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/ImageCheck/Database/PageIssuesLanguageScenario.csv');
        $this->setUpBackendUserWithLanguage(1);

        $this->assertSame([60, 61, 62], $this->recordUidsOfIssues(6));
    }

    #[Test]
    public function omitsFindingsInLanguagesTheUserMayNotAccess(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/ImageCheck/Database/PageIssuesLanguageScenario.csv');
        $this->setUpBackendUserWithLanguage(3);

        // 62 is "all languages" (-1), which the core never restricts.
        $this->assertSame([60, 62], $this->recordUidsOfIssues(6));
    }

    /**
     * @return iterable<string, array{mixed, list<int>}>
     */
    public static function requestedLanguages(): iterable
    {
        yield 'translation' => ['1', [61, 62]];
        yield 'default language' => ['0', [60, 62]];
        yield 'both' => ['0,1', [60, 61, 62]];
        yield 'empty' => ['', [60, 61, 62]];
        yield 'invalid entries dropped' => ['abc,1', [61, 62]];
        yield 'nothing valid' => ['abc', [60, 61, 62]];
        yield 'array' => [['1'], [60, 61, 62]];
    }

    /**
     * 62 is "all languages" (-1) and stays in every selection.
     *
     * @param list<int> $expected
     */
    #[Test]
    #[DataProvider('requestedLanguages')]
    public function limitsTheListToTheRequestedLanguages(mixed $languages, array $expected): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/ImageCheck/Database/PageIssuesLanguageScenario.csv');
        $this->setUpBackendUserWithLanguage(1);

        $this->assertSame($expected, $this->recordUidsOfIssues(6, $languages));
    }

    #[Test]
    public function keepsTheLanguageAccessCheckOnTopOfTheRequestedLanguages(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/ImageCheck/Database/PageIssuesLanguageScenario.csv');
        $this->setUpBackendUserWithLanguage(3);

        $this->assertSame([62], $this->recordUidsOfIssues(6, '1'));
    }

    /**
     * @return iterable<string, array{mixed, int|null}>
     */
    public static function otherLanguageCounts(): iterable
    {
        yield 'translation shown' => ['1', 1];
        yield 'default language shown' => ['0', 1];
        yield 'both shown' => ['0,1', null];
        yield 'no limit' => [null, null];
    }

    /**
     * Only the number of the findings in the other languages leaves the server; the marker has no nodes, so no
     * alt text of a hidden language can be in it.
     */
    #[Test]
    #[DataProvider('otherLanguageCounts')]
    public function countsTheFindingsInTheOtherLanguages(mixed $languages, ?int $expected): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/ImageCheck/Database/PageIssuesLanguageScenario.csv');
        $this->setUpBackendUserWithLanguage(1);

        $this->assertSame($expected, $this->otherLanguagesCount(6, $languages));
    }

    #[Test]
    public function doesNotCountFindingsInLanguagesTheUserMayNotAccess(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/ImageCheck/Database/PageIssuesLanguageScenario.csv');
        $this->setUpBackendUserWithLanguage(3);

        // Language 1 is not accessible: it is neither listed nor counted.
        $this->assertNull($this->otherLanguagesCount(6, '0'));
        // The default language is the only other one the user may see.
        $this->assertSame(1, $this->otherLanguagesCount(6, '1'));
    }

    /**
     * @return iterable<string, array{string, mixed, int|null}>
     */
    public static function otherLanguageCountsOfAColumn(): iterable
    {
        // The comparison view lists each language in its own column: what the other column shows is no finding
        // "in another language".
        yield 'the other column is shown too' => ['1', '0,1', null];
        yield 'only this column is shown' => ['1', '1', 1];
        yield 'invalid entries dropped' => ['1', 'abc,0,1', null];
        yield 'nothing valid counts against the listed languages' => ['1', 'abc', 1];
        yield 'array counts against the listed languages' => ['1', ['0', '1'], 1];
    }

    #[Test]
    #[DataProvider('otherLanguageCountsOfAColumn')]
    public function countsOnlyTheFindingsOutsideTheShownLanguagesAsOther(string $languages, mixed $shown, ?int $expected): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/ImageCheck/Database/PageIssuesLanguageScenario.csv');
        $this->setUpBackendUserWithLanguage(1);

        $this->assertSame($expected, $this->otherLanguagesCount(6, $languages, $shown));
        // The list itself stays limited to the languages of the column.
        $request = $this->request(6)->withQueryParams(['id' => 6, 'languages' => $languages, 'shown' => $shown]);
        $issues = json_decode((string)$this->get(PageIssuesController::class)->issuesAction($request)->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $uids = [];
        foreach ($issues as $issue) {
            foreach ($issue['nodes'] as $node) {
                $uids[] = $node['record']['uid'];
            }
        }
        sort($uids);
        $this->assertSame([61, 62], $uids);
    }

    #[Test]
    public function doesNotCountFindingsOfAShownLanguageTheUserMayNotAccess(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/ImageCheck/Database/PageIssuesLanguageScenario.csv');
        $this->setUpBackendUserWithLanguage(3);

        $this->assertNull($this->otherLanguagesCount(6, '0', '0,1'));
    }

    private function otherLanguagesCount(int $pageId, mixed $languages, mixed $shown = null): ?int
    {
        $request = $this->request($pageId);
        if ($languages !== null) {
            $request = $request->withQueryParams(['id' => $pageId, 'languages' => $languages]);
        }
        if ($shown !== null) {
            $request = $request->withQueryParams([...$request->getQueryParams(), 'shown' => $shown]);
        }
        $issues = json_decode((string)$this->get(PageIssuesController::class)->issuesAction($request)->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $markers = array_values(array_filter($issues, static fn(array $issue): bool => $issue['id'] === 'image-check/other-languages'));
        if ($markers === []) {
            return null;
        }
        $this->assertSame([], $markers[0]['nodes']);
        $this->assertCount(1, $markers);

        return $markers[0]['count'];
    }

    /**
     * @return list<int>
     */
    private function recordUidsOfIssues(int $pageId, mixed $languages = null): array
    {
        $request = $this->request($pageId);
        if ($languages !== null) {
            $request = $request->withQueryParams(['id' => $pageId, 'languages' => $languages]);
        }
        $response = $this->get(PageIssuesController::class)->issuesAction($request);
        $this->assertSame(200, $response->getStatusCode());

        $uids = [];
        foreach (json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR) as $issue) {
            foreach ($issue['nodes'] as $node) {
                $uids[] = $node['record']['uid'];
            }
        }
        $uids = array_values(array_unique($uids));
        sort($uids);

        return $uids;
    }
}
