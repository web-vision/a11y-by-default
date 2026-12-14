<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Service;

use Composer\InstalledVersions;
use FGTCLB\A11yByDefault\Service\IssueClassificationService;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * A language falling back to the default language shows the default elements without a visible translation, judged
 * by the translations of the workspace of the context.
 */
final class ContentFactsWorkspaceLanguageTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected function setUp(): void
    {
        if (!InstalledVersions::isInstalled('typo3/cms-workspaces')) {
            $this->markTestSkipped('typo3/cms-workspaces is not installed.');
        }
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/content_facts_workspace_translations.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/developer_corner_be_users.csv');
        $this->setUpBackendUser(1);
        $path = Environment::getConfigPath() . '/sites/testing/config.yaml';
        GeneralUtility::mkdir_deep(dirname($path));
        GeneralUtility::writeFile($path, <<<YAML
rootPageId: 1
base: 'http://localhost/'
languages:
  -
    title: English
    enabled: true
    languageId: 0
    base: /
    locale: en_US.UTF-8
  -
    title: German
    enabled: true
    languageId: 1
    base: /de/
    locale: de_DE.UTF-8
    fallbackType: fallback
    fallbacks: '0'
YAML, true);
    }

    protected function tearDown(): void
    {
        if (!InstalledVersions::isInstalled('typo3/cms-workspaces')) {
            return;
        }
        parent::tearDown();
    }

    #[Test]
    public function takesTheTranslationsOfTheWorkspaceIntoAccount(): void
    {
        $GLOBALS['BE_USER']->workspace = 1;
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect(1));

        $metadata = $this->get(IssueClassificationService::class)->getPageContentMetadata(1, 1);

        $this->assertSame(
            [
                [51, 'Default, translation hidden in workspace'],
                [53, 'Default only'],
                [150, 'Translation new in workspace'],
            ],
            $this->uidsAndHeaders($metadata),
        );
    }

    #[Test]
    public function takesTheLiveTranslationsIntoAccountInTheLiveWorkspace(): void
    {
        $metadata = $this->get(IssueClassificationService::class)->getPageContentMetadata(1, 1);

        $this->assertSame(
            [
                [50, 'Default, translated in workspace'],
                [52, 'Translation hidden in workspace'],
                [53, 'Default only'],
            ],
            $this->uidsAndHeaders($metadata),
        );
    }

    /**
     * @param list<array{uid: int, header: string}> $metadata
     * @return list<array{0: int, 1: string}>
     */
    private function uidsAndHeaders(array $metadata): array
    {
        $result = array_map(static fn(array $row): array => [$row['uid'], $row['header']], $metadata);
        sort($result);

        return $result;
    }
}
