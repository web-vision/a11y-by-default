<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\FormEngine;

use FGTCLB\A11yByDefault\AltText\AltTextAccess;
use FGTCLB\A11yByDefault\AltText\AltTextRequestResolver;
use FGTCLB\A11yByDefault\Exception\AltTextRequestRejectedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Renders through the real NodeFactory: that proves the nodeRegistry entry and the DI wiring of the wizard.
 */
final class AiAltTextWizardTest extends FunctionalTestCase
{
    use FormEngineTestTrait;

    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Images/dummy.jpg' => 'fileadmin/dummy.jpg',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/AiAltTextControllerScenario.csv');
    }

    /**
     * @param array<string, mixed> $databaseRow
     * @return array<string, mixed>
     */
    private function render(string $tableName, array $databaseRow, int $effectivePid): array
    {
        $itemFormElName = 'data[' . $tableName . '][' . $databaseRow['uid'] . '][alternative]';

        return $this->createNode([
            'renderType' => 'a11yByDefaultAiAltTextWizard',
            'tableName' => $tableName,
            'databaseRow' => $databaseRow,
            'effectivePid' => $effectivePid,
            'fieldName' => 'alternative',
            'parameterArray' => ['itemFormElName' => $itemFormElName, 'fieldConf' => ['config' => []]],
            'request' => $this->request(),
        ])->render();
    }

    /**
     * Functional tests do not run the backend request that switches the storage to evaluating the permissions of
     * the user. Without a file mount and without file permissions, every file lies outside the user's mounts.
     */
    private function evaluateStoragePermissions(bool $wholeStorageMounted): void
    {
        $storage = $this->get(StorageRepository::class)->findByUid(1);
        $this->assertNotNull($storage);
        $storage->setEvaluatePermissions(true);
        if ($wholeStorageMounted) {
            $storage->setUserPermissions(['readFile' => true]);
            $storage->addFileMount('/');
        }
    }

    #[Test]
    public function offersTheButtonToAUserWithAccessToTheAccessibilityModule(): void
    {
        $this->signIn(2);

        $result = $this->render('sys_file_reference', ['uid' => 1, 'uid_local' => [['table' => 'sys_file', 'uid' => 1]], 'sys_language_uid' => [0]], 1);

        $this->assertStringContainsString('t3js-a11y-ai-generate-alt', $result['html']);
        $this->assertCount(1, $result['javaScriptModules']);
    }

    /**
     * The messages of the button are read from TYPO3.lang, which FormEngine fills from these files.
     */
    #[Test]
    public function registersLabelFilesThePageRendererCanRead(): void
    {
        $this->signIn(2);

        $result = $this->render('sys_file_reference', ['uid' => 1, 'uid_local' => [['table' => 'sys_file', 'uid' => 1]], 'sys_language_uid' => [0]], 1);

        $this->assertNotSame([], $result['additionalInlineLanguageLabelFiles']);
        $languageService = $this->get(LanguageServiceFactory::class)->create('default');
        foreach ($result['additionalInlineLanguageLabelFiles'] as $labelFile) {
            $labels = $languageService->getLabelsFromResource($labelFile);
            $this->assertArrayHasKey('aiAltText.error.generationFailed', $labels);
        }
    }

    #[Test]
    public function offersNothingToAUserWithoutAccessToTheAccessibilityModule(): void
    {
        $this->signIn(5);

        $result = $this->render('sys_file_reference', ['uid' => 1, 'sys_language_uid' => [0]], 1);

        $this->assertSame('', $result['html']);
        $this->assertSame([], $result['javaScriptModules']);
        $this->assertSame([], $result['additionalInlineLanguageLabelFiles']);
    }

    /**
     * The alt text is a required field, so a new reference cannot be saved
     * without it -- the button has to work before the first save, from the
     * file the editor just picked rather than from a record UID.
     */
    #[Test]
    public function rendersAButtonCarryingTheSelectedFileForAnUnsavedReference(): void
    {
        $this->signIn(1);

        $html = $this->render('sys_file_reference', [
            'uid' => 'NEW68f5e1b2c3d4e',
            'uid_local' => [['table' => 'sys_file', 'uid' => 1, 'title' => 'dummy.jpg']],
            'sys_language_uid' => 1,
        ], 1)['html'];

        $this->assertStringContainsString('t3js-a11y-ai-generate-alt', $html);
        $this->assertStringNotContainsString('data-record-uid', $html);
        $this->assertStringContainsString('data-file-uid="1"', $html);
        $this->assertStringContainsString('data-pid="1"', $html);
        $this->assertStringContainsString('data-language-uid="1"', $html);
        $this->assertStringContainsString('data-record-table="sys_file_reference"', $html);
    }

    /**
     * Depending on the major, FormEngine hands select-like fields over either
     * as the bare value or as a list of selected values.
     */
    #[Test]
    public function acceptsTheLanguageOfAnUnsavedReferenceAsAList(): void
    {
        $this->signIn(1);

        $html = $this->render('sys_file_reference', [
            'uid' => 'NEW1',
            'uid_local' => [['table' => 'sys_file', 'uid' => 1]],
            'sys_language_uid' => ['1'],
        ], 1)['html'];

        $this->assertStringContainsString('data-language-uid="1"', $html);
    }

    /**
     * A button the route refuses only ever fails, so both apply the same rule to the record the wizard sits on.
     *
     * @param array<string, mixed> $databaseRow
     * @param array<string, int|string> $queryParams
     */
    #[Test]
    #[DataProvider('accessScenarios')]
    public function rendersTheButtonExactlyWhereTheRouteAcceptsTheRequest(
        array $databaseRow,
        int $effectivePid,
        array $queryParams,
        bool $wholeStorageMounted,
        bool $expected,
    ): void {
        $this->signIn(2);
        $this->evaluateStoragePermissions($wholeStorageMounted);
        $resolver = new AltTextRequestResolver(
            $this->get(ResourceFactory::class),
            $this->get(ConnectionPool::class),
            new NullLogger(),
            $this->get(AltTextAccess::class),
        );

        $html = $this->render((string)$queryParams['recordTable'], $databaseRow, $effectivePid)['html'];
        try {
            $resolver->resolve($queryParams, $GLOBALS['BE_USER']);
            $accepted = true;
        } catch (AltTextRequestRejectedException) {
            $accepted = false;
        }

        $this->assertSame($expected, str_contains($html, 't3js-a11y-ai-generate-alt'), 'button');
        $this->assertSame($expected, $accepted, 'route');
    }

    public static function accessScenarios(): \Generator
    {
        yield 'stored reference to a file outside the file mounts, on a page the user may edit' => [
            'databaseRow' => ['uid' => 1, 'uid_local' => [['table' => 'sys_file', 'uid' => 1]], 'sys_language_uid' => [0]],
            'effectivePid' => 1,
            'queryParams' => ['recordTable' => 'sys_file_reference', 'recordUid' => 1],
            'wholeStorageMounted' => false,
            'expected' => false,
        ];
        yield 'stored reference to a file inside the file mounts, on a page the user may edit' => [
            'databaseRow' => ['uid' => 1, 'uid_local' => [['table' => 'sys_file', 'uid' => 1]], 'sys_language_uid' => [0]],
            'effectivePid' => 1,
            'queryParams' => ['recordTable' => 'sys_file_reference', 'recordUid' => 1],
            'wholeStorageMounted' => true,
            'expected' => true,
        ];
        yield 'stored reference on a page the user may not edit' => [
            'databaseRow' => ['uid' => 3, 'uid_local' => [['table' => 'sys_file', 'uid' => 1]], 'sys_language_uid' => [0]],
            'effectivePid' => 2,
            'queryParams' => ['recordTable' => 'sys_file_reference', 'recordUid' => 3],
            'wholeStorageMounted' => true,
            'expected' => false,
        ];
        yield 'metadata of a file outside the file mounts' => [
            'databaseRow' => ['uid' => 1, 'file' => [['table' => 'sys_file', 'uid' => 1]], 'sys_language_uid' => [0]],
            'effectivePid' => 0,
            'queryParams' => ['recordTable' => 'sys_file_metadata', 'recordUid' => 1],
            'wholeStorageMounted' => false,
            'expected' => false,
        ];
        yield 'metadata of a file inside the file mounts' => [
            'databaseRow' => ['uid' => 1, 'file' => [['table' => 'sys_file', 'uid' => 1]], 'sys_language_uid' => [0]],
            'effectivePid' => 0,
            'queryParams' => ['recordTable' => 'sys_file_metadata', 'recordUid' => 1],
            'wholeStorageMounted' => true,
            'expected' => true,
        ];
        yield 'unsaved reference to a file outside the file mounts' => [
            'databaseRow' => ['uid' => 'NEW1', 'uid_local' => [['table' => 'sys_file', 'uid' => 1]], 'sys_language_uid' => [0]],
            'effectivePid' => 1,
            'queryParams' => ['recordTable' => 'sys_file_reference', 'fileUid' => 1, 'pid' => 1, 'languageUid' => 0],
            'wholeStorageMounted' => false,
            'expected' => false,
        ];
        yield 'unsaved reference to a file inside the file mounts' => [
            'databaseRow' => ['uid' => 'NEW1', 'uid_local' => [['table' => 'sys_file', 'uid' => 1]], 'sys_language_uid' => [0]],
            'effectivePid' => 1,
            'queryParams' => ['recordTable' => 'sys_file_reference', 'fileUid' => 1, 'pid' => 1, 'languageUid' => 0],
            'wholeStorageMounted' => true,
            'expected' => true,
        ];
        yield 'unsaved reference on a page the user may not edit' => [
            'databaseRow' => ['uid' => 'NEW1', 'uid_local' => [['table' => 'sys_file', 'uid' => 1]], 'sys_language_uid' => [0]],
            'effectivePid' => 2,
            'queryParams' => ['recordTable' => 'sys_file_reference', 'fileUid' => 1, 'pid' => 2, 'languageUid' => 0],
            'wholeStorageMounted' => true,
            'expected' => false,
        ];
    }
}
