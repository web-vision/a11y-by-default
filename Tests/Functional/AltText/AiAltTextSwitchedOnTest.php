<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\AltText;

use FGTCLB\A11yByDefault\Command\GenerateAltTextCommand;
use FGTCLB\A11yByDefault\FormEngine\FieldWizard\AiAltTextWizard;
use FGTCLB\A11yByDefault\Imaging\FalImagePreprocessor;
use FGTCLB\A11yByDefault\Imaging\ImagePreprocessorInterface;
use FGTCLB\A11yByDefault\Vision\Provider\AnthropicProvider;
use FGTCLB\A11yByDefault\Vision\Provider\OllamaProvider;
use FGTCLB\A11yByDefault\Vision\Provider\OpenAiProvider;
use FGTCLB\A11yByDefault\Vision\VisionServiceFactory;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class AiAltTextSwitchedOnTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'a11y_by_default' => [
                'features' => ['aiAltText' => '1'],
            ],
        ],
    ];

    #[Test]
    public function theWizardIsTheOnlyChangeToTheCoreColumns(): void
    {
        foreach (['sys_file_reference', 'sys_file_metadata'] as $table) {
            $coreTca = require dirname(__DIR__, 3) . '/.Build/vendor/typo3/cms-core/Configuration/TCA/' . $table . '.php';
            $column = $GLOBALS['TCA'][$table]['columns']['alternative'];

            $this->assertSame(
                ['a11yByDefaultAiAltText' => ['renderType' => 'a11yByDefaultAiAltTextWizard']],
                $column['config']['fieldWizard'],
            );

            unset($column['config']['fieldWizard'], $column['displayCond']);
            $coreColumn = $coreTca['columns']['alternative'];
            unset($coreColumn['config']['fieldWizard']);
            $this->assertSame($coreColumn, $column, 'Only the field wizard of ' . $table . '.alternative may differ.');
        }
    }

    #[Test]
    public function theWizardNodeIsRegistered(): void
    {
        $nodes = array_column($GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'], 'class', 'nodeName');

        $this->assertSame(AiAltTextWizard::class, $nodes['a11yByDefaultAiAltTextWizard']);
    }

    #[Test]
    public function theCommandIsRegisteredWithItsName(): void
    {
        $this->assertSame('a11y-by-default:generate-alt-text', $this->get(GenerateAltTextCommand::class)->getName());
    }

    #[Test]
    public function theInterfaceResolvesToTheFalImplementation(): void
    {
        $this->assertInstanceOf(FalImagePreprocessor::class, $this->get(ImagePreprocessorInterface::class));
    }

    #[Test]
    public function everyProviderIsCollectedByTheFactoryThroughTheTag(): void
    {
        $this->assertInstanceOf(OllamaProvider::class, $this->get(OllamaProvider::class));
        $this->assertInstanceOf(OpenAiProvider::class, $this->get(OpenAiProvider::class));
        $this->assertInstanceOf(AnthropicProvider::class, $this->get(AnthropicProvider::class));

        // The default provider is Ollama without an endpoint: the factory iterates all tagged providers and then
        // reports the unusable configuration instead of failing on the container.
        $this->expectExceptionMessageMatches('/"ollama" is not available/');
        $this->get(VisionServiceFactory::class)->getDefault();
    }
}
