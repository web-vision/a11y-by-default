<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Command;

use FGTCLB\A11yByDefault\AltText\AltTextGenerator;
use FGTCLB\A11yByDefault\AltText\AltTextPromptBuilder;
use FGTCLB\A11yByDefault\AltText\AltTextWriter;
use FGTCLB\A11yByDefault\AltText\MissingAltTextFinder;
use FGTCLB\A11yByDefault\AltText\RateLimitRetryingGenerator;
use FGTCLB\A11yByDefault\AltText\RecordLanguageResolver;
use FGTCLB\A11yByDefault\AltText\Sleeper;
use FGTCLB\A11yByDefault\Command\GenerateAltTextCommand;
use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Exception\RateLimitedException;
use FGTCLB\A11yByDefault\Imaging\GdImagePreprocessor;
use FGTCLB\A11yByDefault\Vision\ImageDescriptionResult;
use FGTCLB\A11yByDefault\Vision\VisionProviderInterface;
use FGTCLB\A11yByDefault\Vision\VisionServiceFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The vision call itself is faked throughout: real HTTP requests to Ollama,
 * OpenAI or Anthropic have no place in a functional test suite. What is under
 * test here is the surrounding TYPO3 wiring -- the query that finds images
 * without alt text, respecting --limit and --dry-run, and persisting the
 * result back to sys_file_metadata.
 */
final class GenerateAltTextCommandTest extends FunctionalTestCase
{
    /**
     * ext_emconf.php declares fluid_styled_content and rte_ckeditor as
     * dependencies, so the package collection refuses to load
     * image_a11y_check without them, even though this test never renders
     * anything.
     */
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Images/dummy.jpg' => 'fileadmin/dummy.jpg',
    ];

    protected array $configurationToUseInTestInstance = [
        'GFX' => [
            'processor_enabled' => false,
        ],
    ];

    /**
     * @param (callable(VisionProviderInterface&MockObject): void)|null $configureProvider
     *        Overrides the default "just return $description" stub, e.g. to inspect the
     *        prompt actually passed to describeImage().
     */
    private Sleeper $sleeper;

    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['a11y_by_default']['features']['aiAltText'] = '1';
        // The core column has no length limit; an integrator may set one, and the command has to honour it.
        $GLOBALS['TCA']['sys_file_metadata']['columns']['alternative']['config']['max'] = 250;
    }

    private function buildCommand(
        string $description = 'A generated description.',
        ?callable $configureProvider = null,
        ?int $confirmAboveImageCount = null,
    ): GenerateAltTextCommand {
        /** @var VisionProviderInterface&MockObject $provider */
        $provider = $this->createMock(VisionProviderInterface::class);
        if ($configureProvider !== null) {
            $configureProvider($provider);
        } else {
            $provider->method('describeImage')->willReturn(
                new ImageDescriptionResult($description, 'fake', 'fake-model', 1)
            );
        }

        $provider->method('getProviderName')->willReturn('ollama');
        $provider->method('isAvailable')->willReturn(true);

        $altTextGenerator = new AltTextGenerator(
            new VisionServiceFactory([$provider], $this->get(FeatureToggles::class)),
            $this->get(RecordLanguageResolver::class),
            $this->get(AltTextPromptBuilder::class),
            // These tests run without a graphics processor, so the file processing has nothing to do here. The
            // GD implementation is what runs.
            $this->get(GdImagePreprocessor::class),
        );

        // The real sleeper waits between rate-limit retries; this one records the delays instead.
        $this->sleeper = new class () implements Sleeper {
            /** @var list<int> */
            public array $pauses = [];

            public function sleep(int $seconds): void
            {
                $this->pauses[] = $seconds;
            }
        };

        return new GenerateAltTextCommand(
            $this->get(FeatureToggles::class),
            $this->get(MissingAltTextFinder::class),
            new RateLimitRetryingGenerator($altTextGenerator, $this->sleeper),
            $this->get(AltTextWriter::class),
            $this->get(ResourceFactory::class),
            $this->get(SiteFinder::class),
            $confirmAboveImageCount ?? 50,
        );
    }

    private function writeTestSiteConfiguration(): void
    {
        $path = Environment::getConfigPath() . '/sites/testing/config.yaml';
        GeneralUtility::mkdir_deep(dirname($path));

        $configuration = <<<'YAML'
rootPageId: 1
base: 'http://localhost/'
languages:
  -
    title: English
    enabled: true
    languageId: 0
    base: /
    locale: en_US.UTF-8
    navigationTitle: English
    flag: us
  -
    title: Deutsch
    enabled: true
    languageId: 1
    base: /de/
    locale: de_DE.UTF-8
    navigationTitle: Deutsch
    flag: de
YAML;

        GeneralUtility::writeFile($path, $configuration, true);
    }

    private function alternativeOf(int $metadataUid): ?string
    {
        $row = $this->get(ConnectionPool::class)
            ->getConnectionForTable('sys_file_metadata')
            ->select(['alternative'], 'sys_file_metadata', ['uid' => $metadataUid])
            ->fetchAssociative();

        return $row === false ? null : (string)$row['alternative'];
    }

    #[Test]
    public function generatesAndPersistsAltTextOnlyForImagesWithoutOne(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $tester = new CommandTester($this->buildCommand('A generated description.'));
        $exitCode = $tester->execute([]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringContainsString('2 processed, 0 errors', $tester->getDisplay());

        // uid 1 and 4 had no alt text and are images -> processed.
        $this->assertSame('A generated description.', $this->alternativeOf(1));
        $this->assertSame('A generated description.', $this->alternativeOf(4));

        // uid 2 already had alt text -> left untouched.
        $this->assertSame('Existing alt text', $this->alternativeOf(2));

        // uid 3 is not an image -> left untouched.
        $this->assertSame('', $this->alternativeOf(3));
    }

    #[Test]
    public function dryRunDoesNotPersistAnyChange(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $tester = new CommandTester($this->buildCommand('Should not be saved.'));
        $exitCode = $tester->execute(['--dry-run' => true]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringContainsString('dry-run, nothing persisted', $tester->getDisplay());
        $this->assertSame('', $this->alternativeOf(1));
        $this->assertSame('', $this->alternativeOf(4));
    }

    /**
     * --limit defaults to 0 (all), so a bare invocation on a large,
     * unfiltered media library would otherwise send every image to the
     * configured vision provider without warning.
     */
    #[Test]
    public function asksForConfirmationOnALargeUnfilteredRunAndProceedsWhenConfirmed(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $tester = new CommandTester($this->buildCommand(confirmAboveImageCount: 1));
        $tester->setInputs(['yes']);
        $exitCode = $tester->execute([]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringContainsString('This will send 2 images', $tester->getDisplay());
        $this->assertStringContainsString('2 processed, 0 errors', $tester->getDisplay());
        $this->assertSame('A generated description.', $this->alternativeOf(1));
    }

    #[Test]
    public function abortsWithoutProcessingAnythingWhenConfirmationIsDeclined(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $tester = new CommandTester($this->buildCommand(confirmAboveImageCount: 1));
        $tester->setInputs(['no']);
        $exitCode = $tester->execute([]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringContainsString('Aborted', $tester->getDisplay());
        $this->assertSame('', $this->alternativeOf(1));
        $this->assertSame('', $this->alternativeOf(4));
    }

    #[Test]
    public function skipsConfirmationWhenLimitIsGivenExplicitly(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $tester = new CommandTester($this->buildCommand(confirmAboveImageCount: 1));
        // No input queued: a prompt this test does not expect would throw
        // rather than silently pass.
        $exitCode = $tester->execute(['--limit' => 1]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringNotContainsString('This will send', $tester->getDisplay());
    }

    /**
     * A scheduler task or CI step cannot answer a prompt, so an unbounded run
     * there has to fail visibly instead of reporting a successful no-op.
     */
    #[Test]
    public function failsWhenRunNonInteractivelyWithoutLimit(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $tester = new CommandTester($this->buildCommand(confirmAboveImageCount: 1));
        $exitCode = $tester->execute([], ['interactive' => false]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('Refusing to send 2 images', $tester->getDisplay());
        $this->assertSame('', $this->alternativeOf(1));
        $this->assertSame('', $this->alternativeOf(4));
    }

    /**
     * Cron or `docker exec` without -i still report an interactive input, until the confirmation prompt hits EOF
     * and the helper switches it to non-interactive. That must not end as a declined prompt with exit code 0.
     */
    #[Test]
    public function failsWhenThePromptHitsEndOfInputWithoutATerminal(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $input = new ArrayInput([]);
        $stream = fopen('php://memory', 'r+');
        $this->assertIsResource($stream);
        $input->setStream($stream);
        $output = new BufferedOutput();
        $exitCode = $this->buildCommand(confirmAboveImageCount: 1)->run($input, $output);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('Refusing to send 2 images', $output->fetch());
        $this->assertSame('', $this->alternativeOf(1));
    }

    #[Test]
    public function processesEverythingNonInteractivelyWhenConfirmationIsAssumed(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $tester = new CommandTester($this->buildCommand('A generated description.', confirmAboveImageCount: 1));
        $exitCode = $tester->execute(['--yes' => true], ['interactive' => false]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringNotContainsString('This will send', $tester->getDisplay());
        $this->assertSame('A generated description.', $this->alternativeOf(1));
        $this->assertSame('A generated description.', $this->alternativeOf(4));
    }

    #[Test]
    public function limitCapsTheNumberOfProcessedImages(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $tester = new CommandTester($this->buildCommand('A generated description.'));
        $tester->execute(['--limit' => 1]);

        $processed = array_filter(
            [$this->alternativeOf(1), $this->alternativeOf(4)],
            static fn(?string $value): bool => $value === 'A generated description.'
        );

        $this->assertCount(1, $processed);
    }

    #[Test]
    public function reportsSuccessWhenNoImageIsMissingAltText(): void
    {
        $tester = new CommandTester($this->buildCommand());
        $exitCode = $tester->execute([]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringContainsString('No images without alt text found.', $tester->getDisplay());
    }

    #[Test]
    public function generatesAltTextForNonDefaultLanguageMetadataToo(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextLanguageScenario.csv');

        $tester = new CommandTester($this->buildCommand('A generated description.'));
        $exitCode = $tester->execute([]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringContainsString('2 processed, 0 errors', $tester->getDisplay());
        $this->assertSame('A generated description.', $this->alternativeOf(1));
        $this->assertSame('A generated description.', $this->alternativeOf(2));
    }

    #[Test]
    public function passesTheDefaultBitvPromptWhenNoLanguageIsResolvable(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextLanguageScenario.csv');

        $prompts = [];
        $tester = new CommandTester($this->buildCommand(
            configureProvider: function (VisionProviderInterface&MockObject $provider) use (&$prompts): void {
                $provider->method('describeImage')->willReturnCallback(
                    function (string $image, string $mimeType, string $prompt) use (&$prompts): ImageDescriptionResult {
                        $prompts[] = $prompt;

                        return new ImageDescriptionResult('A generated description.', 'fake', 'fake-model', 1);
                    }
                );
            }
        ));

        // No site is configured in this test instance, so RecordLanguageResolver
        // cannot resolve a SiteLanguage for either row -> plain default prompt.
        $tester->execute([]);

        $this->assertCount(2, $prompts);
        foreach ($prompts as $prompt) {
            $this->assertStringContainsString('BITV 2.0', $prompt);
            $this->assertStringNotContainsString('ISO 639-1', $prompt);
        }
    }

    #[Test]
    public function resolvesLanguageFromTheGivenSiteOption(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextLanguageScenario.csv');
        $this->writeTestSiteConfiguration();

        $prompts = [];
        $tester = new CommandTester($this->buildCommand(
            configureProvider: function (VisionProviderInterface&MockObject $provider) use (&$prompts): void {
                $provider->method('describeImage')->willReturnCallback(
                    function (string $image, string $mimeType, string $prompt) use (&$prompts): ImageDescriptionResult {
                        $prompts[] = $prompt;

                        return new ImageDescriptionResult('A generated description.', 'fake', 'fake-model', 1);
                    }
                );
            }
        ));

        $exitCode = $tester->execute(['--site' => 'testing']);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertCount(2, $prompts);
        $this->assertNotEmpty(array_filter(
            $prompts,
            static fn(string $prompt): bool => str_contains($prompt, 'ISO 639-1 code "en"')
        ));
        $this->assertNotEmpty(array_filter(
            $prompts,
            static fn(string $prompt): bool => str_contains($prompt, 'ISO 639-1 code "de"')
        ));
    }

    /**
     * A scheduler task or CI step can only react to a failed run if the exit
     * code says so -- an expired API key must not look like a green run.
     */
    #[Test]
    public function reportsFailureWhenEveryImageFails(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $tester = new CommandTester($this->buildCommand(
            configureProvider: function (VisionProviderInterface&MockObject $provider): void {
                $provider->method('describeImage')->willThrowException(
                    new \RuntimeException('OpenAI API returned HTTP 401', 1797253409)
                );
            }
        ));

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('0 processed, 2 errors', $tester->getDisplay());
        $this->assertSame('', $this->alternativeOf(1));
    }

    #[Test]
    public function reportsFailureOnAPartialFailureButKeepsTheSuccessfulWrites(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $calls = 0;
        $tester = new CommandTester($this->buildCommand(
            configureProvider: function (VisionProviderInterface&MockObject $provider) use (&$calls): void {
                $provider->method('describeImage')->willReturnCallback(
                    function () use (&$calls): ImageDescriptionResult {
                        if (++$calls === 1) {
                            return new ImageDescriptionResult('A generated description.', 'fake', 'fake-model', 1);
                        }

                        throw new \RuntimeException('Ollama API returned HTTP 500', 1797253410);
                    }
                );
            }
        ));

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('1 processed, 1 errors', $tester->getDisplay());

        $written = array_filter(
            [$this->alternativeOf(1), $this->alternativeOf(4)],
            static fn(?string $value): bool => $value === 'A generated description.'
        );
        $this->assertCount(1, $written);
    }

    /**
     * Writing through DataHandler instead of a direct UPDATE is what makes the
     * batch workspace aware and puts its changes into the record history.
     */
    #[Test]
    public function writesThroughDataHandlerSoTheChangeAppearsInTheRecordHistory(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $tester = new CommandTester($this->buildCommand('A generated description.'));
        $tester->execute([]);

        $historyEntry = $this->get(ConnectionPool::class)
            ->getConnectionForTable('sys_history')
            ->select(['history_data'], 'sys_history', ['tablename' => 'sys_file_metadata', 'recuid' => 1])
            ->fetchAssociative();

        $this->assertIsArray($historyEntry, 'The batch write produced no sys_history entry.');
        $this->assertStringContainsString('A generated description.', (string)$historyEntry['history_data']);
        $this->assertSame('A generated description.', $this->alternativeOf(1));
    }

    /**
     * Regression guard for the removed TCA "min" constraint: DataHandler resets
     * a value below "min" to an empty string, so a correct but short alt text
     * would silently never arrive. WCAG knows no minimum length.
     */
    #[Test]
    public function writesAShortButValidAltText(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $tester = new CommandTester($this->buildCommand('Firmenlogo Fes'));

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertSame('Firmenlogo Fes', $this->alternativeOf(1));
    }

    /**
     * DataHandler would truncate mid-sentence. A cut-off alt text is worse than
     * an empty field because it hides the gap, so the batch refuses it instead.
     */
    #[Test]
    public function refusesAnAltTextExceedingTheConfiguredMaximumLength(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $tester = new CommandTester($this->buildCommand(str_repeat('a', 260)));

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('260 characters', $tester->getDisplay());
        $this->assertSame('', $this->alternativeOf(1));
    }

    #[Test]
    public function failsFastWhenTheGivenSiteIdentifierIsUnknown(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextLanguageScenario.csv');

        $tester = new CommandTester($this->buildCommand(
            configureProvider: function (VisionProviderInterface&MockObject $provider): void {
                $provider->expects(self::never())->method('describeImage');
            }
        ));

        $exitCode = $tester->execute(['--site' => 'does-not-exist']);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('does-not-exist', $tester->getDisplay());
        $this->assertSame('', $this->alternativeOf(1));
    }
    /**
     * A hosted vision API will rate-limit a few-thousand-image run sooner or
     * later; counting that as a failed image would leave gaps behind.
     */
    #[Test]
    public function retriesARateLimitedImageWithExponentialBackoff(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $calls = 0;
        $command = $this->buildCommand(
            configureProvider: function (VisionProviderInterface&MockObject $provider) use (&$calls): void {
                $provider->method('describeImage')->willReturnCallback(
                    function () use (&$calls): ImageDescriptionResult {
                        if (++$calls <= 2) {
                            throw new RateLimitedException('OpenAI API rate limit reached', 1797253411);
                        }

                        return new ImageDescriptionResult('A generated description.', 'fake', 'fake-model', 1);
                    }
                );
            }
        );

        $tester = new CommandTester($command);

        $this->assertSame(Command::SUCCESS, $tester->execute(['--limit' => 1]));
        // No Retry-After header, so the delays double: 2s then 4s.
        $this->assertSame([2, 4], $this->sleeper->pauses);
        $this->assertSame('A generated description.', $this->alternativeOf(1));
    }

    #[Test]
    public function prefersTheProvidersRetryAfterHintOverItsOwnBackoff(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $calls = 0;
        $command = $this->buildCommand(
            configureProvider: function (VisionProviderInterface&MockObject $provider) use (&$calls): void {
                $provider->method('describeImage')->willReturnCallback(
                    function () use (&$calls): ImageDescriptionResult {
                        if (++$calls === 1) {
                            throw new RateLimitedException('rate limited', 1797253412, 37);
                        }

                        return new ImageDescriptionResult('A generated description.', 'fake', 'fake-model', 1);
                    }
                );
            }
        );

        (new CommandTester($command))->execute(['--limit' => 1]);

        $this->assertSame([37], $this->sleeper->pauses);
    }

    /**
     * A provider's Retry-After is trusted, but not unconditionally --
     * "Retry-After: 3600" must not sleep the run an hour on a single image.
     */
    #[Test]
    public function capsAnExcessiveRetryAfterHint(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $calls = 0;
        $command = $this->buildCommand(
            configureProvider: function (VisionProviderInterface&MockObject $provider) use (&$calls): void {
                $provider->method('describeImage')->willReturnCallback(
                    function () use (&$calls): ImageDescriptionResult {
                        if (++$calls === 1) {
                            throw new RateLimitedException('rate limited', 1797253413, 3600);
                        }

                        return new ImageDescriptionResult('A generated description.', 'fake', 'fake-model', 1);
                    }
                );
            }
        );

        (new CommandTester($command))->execute(['--limit' => 1]);

        $this->assertSame([60], $this->sleeper->pauses);
    }

    #[Test]
    public function givesUpOnAnImageThatStaysRateLimited(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/GenerateAltTextScenario.csv');

        $command = $this->buildCommand(
            configureProvider: function (VisionProviderInterface&MockObject $provider): void {
                $provider->method('describeImage')->willThrowException(
                    new RateLimitedException('rate limited', 1797253414)
                );
            }
        );

        $tester = new CommandTester($command);

        $this->assertSame(Command::FAILURE, $tester->execute(['--limit' => 1]));
        $this->assertCount(3, $this->sleeper->pauses);
        $this->assertSame('', $this->alternativeOf(1));
    }
}
