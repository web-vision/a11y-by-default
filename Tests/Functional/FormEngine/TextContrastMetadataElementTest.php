<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\FormEngine;

use FGTCLB\A11yByDefault\FormEngine\Element\TextContrastMetadataElement;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Box;
use FGTCLB\A11yByDefault\TextContrast\Measurement\LineMeasurement;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Rgb;
use FGTCLB\A11yByDefault\TextContrast\TextContrastAnalysis;
use FGTCLB\A11yByDefault\TextContrast\TextContrastRepository;
use FGTCLB\A11yByDefault\TextContrast\TextLine;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\NodeFactory;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Renders through the real NodeFactory, which proves the nodeRegistry entry and
 * that v12 takes the element from the DI container (it only does so when the
 * class itself declares setData()).
 */
final class TextContrastMetadataElementTest extends FunctionalTestCase
{
    private const DUMMY = 3;
    private const DOCUMENT = 5;

    protected array $testExtensionsToLoad = [
        'a11y_by_default',
    ];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Images/dummy.jpg' => 'fileadmin/dummy.jpg',
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Files/document.txt' => 'fileadmin/document.txt',
    ];

    protected array $configurationToUseInTestInstance = [
        'GFX' => [
            'processor_enabled' => false,
        ],
        'EXTENSIONS' => [
            'a11y_by_default' => ['features' => ['textContrast' => '1']],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/TextContrastScenario.csv');
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($GLOBALS['BE_USER']);
    }

    /**
     * @return array<string, mixed>
     */
    private function renderResult(int $fileUid = self::DUMMY): array
    {
        return GeneralUtility::makeInstance(NodeFactory::class)->create([
            'renderType' => 'a11yByDefaultTextContrast',
            'tableName' => 'sys_file_metadata',
            // FormEngine hands the file over as a list of selected items (select field).
            'databaseRow' => ['uid' => $fileUid, 'file' => [(string)$fileUid], 'sys_language_uid' => [0]],
            'fieldName' => 'tx_a11ybydefault_text_contrast',
            'parameterArray' => ['itemFormElName' => 'data[sys_file_metadata][' . $fileUid . '][tx_a11ybydefault_text_contrast]', 'fieldConf' => ['config' => []]],
        ])->render();
    }

    private function render(int $fileUid = self::DUMMY): string
    {
        return (string)($this->renderResult($fileUid)['html'] ?? '');
    }

    /**
     * @param array<string, mixed> $result
     * @return list<string>
     */
    private function javaScriptModuleNames(array $result): array
    {
        return array_values(array_map(
            static fn(JavaScriptModuleInstruction $instruction): string => $instruction->getName(),
            $result['javaScriptModules'] ?? [],
        ));
    }

    #[Test]
    public function isResolvedThroughNodeFactory(): void
    {
        $node = GeneralUtility::makeInstance(NodeFactory::class)->create([
            'renderType' => 'a11yByDefaultTextContrast',
            'tableName' => 'sys_file_metadata',
            'databaseRow' => ['uid' => self::DUMMY, 'file' => [(string)self::DUMMY]],
        ]);

        $this->assertInstanceOf(TextContrastMetadataElement::class, $node);
    }

    /**
     * The dialog reads its labels from TYPO3.lang, which FormEngine fills from these files.
     */
    #[Test]
    public function registersLabelFilesThePageRendererCanRead(): void
    {
        $labelFiles = $this->renderResult()['additionalInlineLanguageLabelFiles'] ?? [];

        $this->assertNotSame([], $labelFiles);
        $languageService = $this->get(LanguageServiceFactory::class)->create('default');
        foreach ($labelFiles as $labelFile) {
            $this->assertArrayHasKey('textContrast.dialog.title', $languageService->getLabelsFromResource($labelFile));
        }
    }

    #[Test]
    public function rendersButtonForImage(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('t3js-a11y-text-contrast-analyze', $html);
        $this->assertStringContainsString('data-file-uid="3"', $html);
        $this->assertStringContainsString('data-view="full"', $html);
        $this->assertStringContainsString('not checked yet', $html);
    }

    #[Test]
    public function acceptsTheFileAsScalar(): void
    {
        $html = (string)(GeneralUtility::makeInstance(NodeFactory::class)->create([
            'renderType' => 'a11yByDefaultTextContrast',
            'tableName' => 'sys_file_metadata',
            'databaseRow' => ['uid' => 7, 'file' => self::DUMMY],
        ])->render()['html'] ?? '');

        $this->assertStringContainsString('data-file-uid="3"', $html);
    }

    #[Test]
    public function emptyForNonImage(): void
    {
        $result = $this->renderResult(self::DOCUMENT);

        $this->assertSame('', (string)($result['html'] ?? ''));
        $this->assertSame([], $this->javaScriptModuleNames($result));
    }

    #[Test]
    public function emptyForAnUnknownFile(): void
    {
        $this->assertSame('', $this->render(999));
    }

    #[Test]
    public function emptyWhenDisabled(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['a11y_by_default']['features']['textContrast'] = '0';

        $result = $this->renderResult();

        $this->assertSame('', (string)($result['html'] ?? ''));
        $this->assertSame([], $this->javaScriptModuleNames($result));
    }

    #[Test]
    public function emptyForOtherTables(): void
    {
        $html = (string)(GeneralUtility::makeInstance(NodeFactory::class)->create([
            'renderType' => 'a11yByDefaultTextContrast',
            'tableName' => 'sys_file_reference',
            'databaseRow' => ['uid' => 1, 'file' => [(string)self::DUMMY]],
        ])->render()['html'] ?? '');

        $this->assertSame('', $html);
    }

    #[Test]
    public function loadsJavaScriptModule(): void
    {
        $result = $this->renderResult();

        $this->assertContains('@fgtclb/a11y-by-default/text-contrast.js', $this->javaScriptModuleNames($result));
        $this->assertContains('EXT:a11y_by_default/Resources/Private/Language/locallang_textcontrast.xlf', $result['additionalInlineLanguageLabelFiles'] ?? []);
    }

    /**
     * The view carries its own title.
     */
    #[Test]
    public function claimsTheFieldLabel(): void
    {
        $this->assertTrue($this->renderResult()['labelHasBeenHandled'] ?? false);
    }

    #[Test]
    public function showsStoredResultWithoutAnalyzeButtonForUserWithoutRight(): void
    {
        $this->get(TextContrastRepository::class)->save(new TextContrastAnalysis(
            self::DUMMY,
            '3d148ed9731de58721eb9ef687c877cd63418bff',
            0,
            CheckSeverity::WARNING,
            'fake',
            'fake-model',
            1765000000,
            200,
            100,
            [new TextLine('Headline', new Box(10, 20, 60, 40), new Rgb(255, 255, 255), false, new LineMeasurement(1.25, 1.25, 0.0, 3), null, CheckSeverity::WARNING)],
        ));
        $this->setUpBackendUser(3);
        $storage = $this->get(StorageRepository::class)->findByUid(1);
        $this->assertNotNull($storage);
        $storage->setEvaluatePermissions(true);
        $storage->setUserPermissions(['readFolder' => true, 'readFile' => true]);
        $storage->addFileMount('/');

        $html = $this->render();

        $this->assertStringContainsString('1.2 : 1', $html);
        $this->assertStringContainsString('Headline', $html);
        $this->assertStringNotContainsString('t3js-a11y-text-contrast-analyze', $html);
    }

    #[Test]
    public function emptyForUserOutsideFileMount(): void
    {
        $this->setUpBackendUser(4);
        $storage = $this->get(StorageRepository::class)->findByUid(1);
        $this->assertNotNull($storage);
        $storage->setEvaluatePermissions(true);
        $storage->setUserPermissions(['readFolder' => true, 'readFile' => true]);

        $this->assertSame('', $this->render());
    }
}
