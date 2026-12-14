<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\NoGd;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Controller\TextContrastController;
use FGTCLB\A11yByDefault\FormEngine\Element\TextContrastMetadataElement;
use FGTCLB\A11yByDefault\ImageCheck\Rule\TextContrastCheck;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Text contrast switched on in PHP without GD ("runTests.sh -s functionalNoGd"): the feature has to stay off, tell
 * administrators why, and say nothing to anyone else.
 */
#[Group('no-gd')]
final class TextContrastWithoutGdTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'a11y_by_default' => ['features' => ['textContrast' => '1']],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/TextContrastScenario.csv');
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
    }

    #[Test]
    public function theSwitchIsOnButTheFeatureIsNotEffective(): void
    {
        $toggles = $this->get(FeatureToggles::class);

        $this->assertFalse(extension_loaded('gd'), 'This test must run with GD unloaded, use "runTests.sh -s functionalNoGd".');
        $this->assertTrue($toggles->textContrastConfigured());
        $this->assertFalse($toggles->textContrastEnabled());
        $this->assertFalse($this->get(TextContrastCheck::class)->isEnabled());
    }

    #[Test]
    public function theRoutesAnswerNotFound(): void
    {
        $controller = $this->get(TextContrastController::class);
        $request = (new ServerRequest())->withQueryParams(['fileUid' => 1]);

        $this->assertSame(404, $controller->showAction($request)->getStatusCode());
        $this->assertSame(404, $controller->analyzeAction($request)->getStatusCode());
    }

    #[Test]
    public function administratorsGetAHintInTheMetadataForm(): void
    {
        $result = $this->renderElement();

        $this->assertStringContainsString('GD', $result['html']);
        $this->assertStringContainsString('role="note"', $result['html']);
        $this->assertSame([], $result['javaScriptModules'] ?? []);
    }

    #[Test]
    public function otherBackendUsersSeeNothing(): void
    {
        $this->setUpBackendUser(2);

        $this->assertSame('', $this->renderElement()['html']);
    }

    /**
     * @return array<string, mixed>
     */
    private function renderElement(): array
    {
        $element = $this->get(TextContrastMetadataElement::class);
        $element->setData([
            'tableName' => 'sys_file_metadata',
            'databaseRow' => ['uid' => 1, 'file' => 1],
            'parameterArray' => ['fieldConf' => ['config' => []], 'itemFormElName' => 'x'],
            'fieldName' => 'tx_a11ybydefault_text_contrast',
        ]);

        return $element->render();
    }
}
