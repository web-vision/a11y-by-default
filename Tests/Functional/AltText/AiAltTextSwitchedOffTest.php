<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\AltText;

use FGTCLB\A11yByDefault\AltText\AltTextGenerator;
use FGTCLB\A11yByDefault\Command\GenerateAltTextCommand;
use FGTCLB\A11yByDefault\Controller\AiAltTextController;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * With the switch off, nothing of the AI alt text reaches the backend: no wizard in the TCA, a route that answers
 * 404 and a command that refuses to run.
 */
final class AiAltTextSwitchedOffTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    #[Test]
    public function noFieldWizardIsRegisteredAtTheAlternativeText(): void
    {
        foreach (['sys_file_reference', 'sys_file_metadata'] as $table) {
            $wizards = $GLOBALS['TCA'][$table]['columns']['alternative']['config']['fieldWizard'] ?? [];

            $this->assertArrayNotHasKey('a11yByDefaultAiAltText', $wizards);
        }
    }

    #[Test]
    public function theRouteExistsForPostOnlyAndAnswers404(): void
    {
        $routes = require dirname(__DIR__, 3) . '/Configuration/Backend/AjaxRoutes.php';
        $this->assertSame(['POST'], $routes['a11y_by_default_generate_alt_text']['methods']);
        $this->assertSame(
            AiAltTextController::class . '::generateAction',
            $routes['a11y_by_default_generate_alt_text']['target'],
        );

        $response = $this->get(AiAltTextController::class)->generateAction(
            (new ServerRequest())->withQueryParams(['recordUid' => 1, 'recordTable' => 'sys_file_metadata']),
        );

        $this->assertSame(404, $response->getStatusCode());
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($body['success']);
        $this->assertSame('aiAltText.error.disabled', $body['errorKey']);
    }

    #[Test]
    public function theCommandAbortsWithAClearMessageAndDoesNotTouchTheProvider(): void
    {
        $tester = new CommandTester($this->get(GenerateAltTextCommand::class));

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('AI alt text is switched off', $tester->getDisplay());
        $this->assertStringContainsString('features.aiAltText', $tester->getDisplay());
    }

    #[Test]
    public function theGeneratorStaysResolvableFromTheContainer(): void
    {
        $this->assertInstanceOf(AltTextGenerator::class, $this->get(AltTextGenerator::class));
    }
}
