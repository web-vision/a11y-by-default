<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Service;

use Composer\InstalledVersions;
use FGTCLB\A11yByDefault\Service\ContentFactsService;
use FGTCLB\A11yByDefault\Service\IssueClassificationService;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The content facts and the content metadata of the browser scan describe the records the frontend renders: in a
 * workspace the workspace versions under the uid of the live record.
 */
final class ContentFactsWorkspaceTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected function setUp(): void
    {
        if (!InstalledVersions::isInstalled('typo3/cms-workspaces')) {
            $this->markTestSkipped('typo3/cms-workspaces is not installed.');
        }
        parent::setUp();
        // ProcessedFile construction hashes the content of the original file, so the files must exist.
        file_put_contents(Environment::getPublicPath() . '/fileadmin/photo.webp', 'stub-image-content');
        file_put_contents(Environment::getPublicPath() . '/fileadmin/photo-with-alt.webp', 'stub-image-content');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/content_facts_workspace.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/developer_corner_be_users.csv');
        $this->setUpBackendUser(1);
    }

    protected function tearDown(): void
    {
        if (!InstalledVersions::isInstalled('typo3/cms-workspaces')) {
            return;
        }
        parent::tearDown();
    }

    private function workInWorkspace(int $workspaceId): void
    {
        $GLOBALS['BE_USER']->workspace = $workspaceId;
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect($workspaceId));
    }

    #[Test]
    public function describesTheContentElementsOfTheWorkspaceUnderTheirLiveUid(): void
    {
        $this->workInWorkspace(1);

        $facts = $this->get(ContentFactsService::class)->getContentFacts(1, 0);

        $this->assertSame([40, 42, 45], $this->sortedKeys($facts));
        $this->assertSame([['text' => 'Workspace header', 'level' => null]], $facts[40]['headings']);
        $this->assertSame([['text' => 'New in workspace', 'level' => null]], $facts[42]['headings']);
    }

    #[Test]
    public function takesTheDecorativeFlagSetInTheWorkspace(): void
    {
        $this->workInWorkspace(1);

        $facts = $this->get(ContentFactsService::class)->getContentFacts(1, 0);

        $this->assertSame(
            [
                ['photo.webp', true],
                ['photo-with-alt.webp', false],
            ],
            $this->decorativeFlags($facts[40]['images']),
        );
    }

    #[Test]
    public function takesTheAlternativeTextChangedInTheWorkspace(): void
    {
        $this->workInWorkspace(1);

        $facts = $this->get(ContentFactsService::class)->getContentFacts(1, 0);

        $this->assertSame(['', 'Workspace alt'], array_column($facts[40]['images'], 'alternative'));
    }

    #[Test]
    public function describesTheImagesOfAContentElementNewInTheWorkspace(): void
    {
        $this->workInWorkspace(1);

        $facts = $this->get(ContentFactsService::class)->getContentFacts(1, 0);

        $this->assertSame(['New in workspace'], array_column($facts[42]['images'], 'alternative'));
    }

    #[Test]
    public function describesTheLiveContentElementsInTheLiveWorkspace(): void
    {
        $facts = $this->get(ContentFactsService::class)->getContentFacts(1, 0);

        $this->assertSame([40, 41, 43, 44], $this->sortedKeys($facts));
        $this->assertSame([['text' => 'Live header', 'level' => null]], $facts[40]['headings']);
        $this->assertSame(
            [
                ['photo.webp', false],
                ['photo-with-alt.webp', false],
            ],
            $this->decorativeFlags($facts[40]['images']),
        );
        $this->assertSame(['', 'Live alt'], array_column($facts[40]['images'], 'alternative'));
        $this->assertSame(['Deleted content'], array_column($facts[41]['images'], 'alternative'));
    }

    #[Test]
    public function listsTheContentMetadataOfTheWorkspaceUnderTheLiveUid(): void
    {
        $this->workInWorkspace(1);

        $metadata = $this->get(IssueClassificationService::class)->getPageContentMetadata(1, 0);

        $this->assertSame(
            [
                [40, 'Workspace header'],
                [42, 'New in workspace'],
                [45, 'Moved here in workspace'],
            ],
            $this->uidsAndHeaders($metadata),
        );
    }

    #[Test]
    public function listsTheLiveContentMetadataInTheLiveWorkspace(): void
    {
        $metadata = $this->get(IssueClassificationService::class)->getPageContentMetadata(1, 0);

        $this->assertSame(
            [
                [40, 'Live header'],
                [41, 'Deleted in workspace'],
                [43, 'Hidden in workspace'],
                [44, 'Moved away in workspace'],
            ],
            $this->uidsAndHeaders($metadata),
        );
    }

    /**
     * @param array<int, mixed> $facts
     * @return list<int>
     */
    private function sortedKeys(array $facts): array
    {
        $keys = array_keys($facts);
        sort($keys);

        return $keys;
    }

    /**
     * @param list<array{fileName: string, isDecorative: bool}> $images
     * @return list<array{0: string, 1: bool}>
     */
    private function decorativeFlags(array $images): array
    {
        return array_map(static fn(array $image): array => [$image['fileName'], $image['isDecorative']], $images);
    }

    /**
     * @param list<array{uid: int, header: string}> $metadata
     * @return list<array{0: int, 1: string}>
     */
    private function uidsAndHeaders(array $metadata): array
    {
        $result = array_map(static fn(array $row): array => [(int)$row['uid'], (string)$row['header']], $metadata);
        sort($result);

        return $result;
    }
}
