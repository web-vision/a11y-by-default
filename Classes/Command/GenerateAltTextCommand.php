<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Command;

use FGTCLB\A11yByDefault\AltText\AltTextWriter;
use FGTCLB\A11yByDefault\AltText\MissingAltTextFinder;
use FGTCLB\A11yByDefault\AltText\RateLimitRetryingGenerator;
use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Batch generation of alternative texts for the images that have none in their file metadata.
 *
 * Every image is reported on its own: a failed one is counted, named and skipped, and the run continues.
 */
#[AsCommand(
    name: 'a11y-by-default:generate-alt-text',
    description: 'Generate AI alt text for images that have no alt text in sys_file_metadata.',
)]
final class GenerateAltTextCommand extends Command
{
    private const CONFIRMATION_REQUIRED_MESSAGE = 'Refusing to send %d images to the configured vision provider without confirmation. Pass --limit for a bounded run, or --yes to process all of them.';

    public function __construct(
        private readonly FeatureToggles $featureToggles,
        private readonly MissingAltTextFinder $finder,
        private readonly RateLimitRetryingGenerator $generator,
        private readonly AltTextWriter $writer,
        private readonly ResourceFactory $resourceFactory,
        private readonly SiteFinder $siteFinder,
        /**
         * Above this count, a run without `--limit` asks for confirmation before sending anything to the vision
         * provider. A small run is assumed to be intentional.
         */
        private readonly int $confirmAboveImageCount = 50,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum number of images to process (0 = all)', 0)
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Run without persisting changes')
            ->addOption(
                'yes',
                'y',
                InputOption::VALUE_NONE,
                'Process every matching image without asking for confirmation, required for an unattended run without --limit',
            )
            ->addOption(
                'site',
                null,
                InputOption::VALUE_REQUIRED,
                'Site identifier used to resolve each image\'s language for the prompt (defaults to the configured default site or the first site)',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$this->featureToggles->aiAltTextEnabled()) {
            $io->error('AI alt text is switched off. Enable "features.aiAltText" in the extension configuration of a11y_by_default and clear the caches.');

            return Command::FAILURE;
        }

        $limit = (int)$input->getOption('limit');
        $dryRun = (bool)$input->getOption('dry-run');

        if ($dryRun) {
            $io->note('Running in dry-run mode — no changes will be persisted.');
        }

        $explicitSite = null;
        $siteIdentifier = $input->getOption('site');
        if ($siteIdentifier !== null) {
            try {
                $explicitSite = $this->siteFinder->getSiteByIdentifier((string)$siteIdentifier);
            } catch (SiteNotFoundException) {
                $io->error(sprintf('Unknown site identifier "%s".', $siteIdentifier));

                return Command::FAILURE;
            }
        }

        $total = $this->finder->count($limit);
        if ($total === 0) {
            $io->success('No images without alt text found.');

            return Command::SUCCESS;
        }

        $io->info(sprintf('Found %d image(s) to process.', $total));

        // A bare invocation on a large media library would send every image to the vision provider without warning,
        // which is direct cost on a hosted API. `--dry-run` only skips the write, not the vision call, so it is no
        // way around this guard.
        if ($limit <= 0 && !$input->getOption('yes') && $total > $this->confirmAboveImageCount) {
            // Nobody can answer a prompt in a scheduler task, in CI or under --no-interaction, and silently doing
            // nothing there would look like a successful run. Refuse loudly enough to fail the job.
            if (!$input->isInteractive()) {
                $io->error(sprintf(self::CONFIRMATION_REQUIRED_MESSAGE, $total));

                return Command::FAILURE;
            }

            $confirmed = $io->confirm(
                sprintf('This will send %d images to the configured vision provider, which may incur cost. Continue?', $total),
                false,
            );
            // Without a TTY (cron, `docker exec` without -i) the prompt hits EOF; the helper then switches the input
            // to non-interactive and answers with the default. That is no declined confirmation but a missing one.
            if (!$confirmed && $this->hasLostItsTerminal($input)) {
                $io->error(sprintf(self::CONFIRMATION_REQUIRED_MESSAGE, $total));

                return Command::FAILURE;
            }
            if (!$confirmed) {
                $io->note('Aborted.');

                return Command::SUCCESS;
            }
        }

        if (!$dryRun) {
            $this->writer->ensureBackendContext();
        }

        return $this->process($io, $total, $limit, $dryRun, $explicitSite);
    }

    private function process(
        SymfonyStyle $io,
        int $total,
        int $limit,
        bool $dryRun,
        ?Site $explicitSite,
    ): int {
        $successCount = 0;
        $errorCount = 0;

        $io->progressStart($total);

        foreach ($this->finder->rows($limit) as $row) {
            $io->progressAdvance();
            $uid = (int)$row['uid'];

            try {
                $result = $this->generator->generate(
                    $this->resourceFactory->getFileObject((int)$row['file']),
                    (int)$row['sys_language_uid'],
                    $explicitSite,
                    static fn(int $delay) => $io->note(sprintf('Rate limited on metadata UID %d, retrying in %d second(s).', $uid, $delay)),
                );

                $rejection = $this->writer->rejectionReason($result->description);
                if ($rejection !== null) {
                    $errorCount++;
                    $io->warning(sprintf('Skipped metadata UID %d: %s', $uid, $rejection));
                    continue;
                }

                if (!$dryRun) {
                    $this->writer->write($uid, $result->description);
                }

                $successCount++;
            } catch (\Exception $exception) {
                $errorCount++;
                $io->warning(sprintf('Failed for metadata UID %d: %s', $uid, $exception->getMessage()));
            }
        }

        $io->progressFinish();

        $summary = sprintf(
            'Done. %d processed, %d errors%s.',
            $successCount,
            $errorCount,
            $dryRun ? ' (dry-run, nothing persisted)' : '',
        );

        if ($errorCount > 0) {
            $io->warning($summary);

            return Command::FAILURE;
        }

        $io->success($summary);

        return Command::SUCCESS;
    }

    /**
     * Not inlined: the guard above has already established that the input was interactive, and the point here is
     * that the prompt itself may have changed that.
     */
    private function hasLostItsTerminal(InputInterface $input): bool
    {
        return !$input->isInteractive();
    }
}
