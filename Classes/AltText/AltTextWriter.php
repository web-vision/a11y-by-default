<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\AltText;

use FGTCLB\A11yByDefault\Exception\AltTextPersistenceException;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Writes a generated alternative text to the metadata of a file.
 *
 * Writes go through the DataHandler, not a direct UPDATE: `sys_file_metadata` is workspace aware, so a direct
 * write would bypass versioning and leave nothing in the record history. That makes a run slower, which is the
 * right trade for a job that mostly waits on a vision API.
 */
final class AltTextWriter
{
    public function __construct(
        private readonly LanguageServiceFactory $languageServiceFactory,
    ) {}

    /**
     * The DataHandler enforces the TCA length constraints itself but silently: it truncates beyond `max` and resets
     * below `min` to an empty string. Both would leave the run reporting success over a record that got nothing or
     * something mangled, so the text is checked first and skipped, never truncated.
     */
    public function rejectionReason(string $description): ?string
    {
        $config = $GLOBALS['TCA']['sys_file_metadata']['columns']['alternative']['config'] ?? [];
        $min = (int)($config['min'] ?? 0);
        $max = (int)($config['max'] ?? 0);
        $length = mb_strlen($description);

        if ($min > 0 && $length < $min) {
            return sprintf('generated alt text is %d characters, below the configured minimum of %d.', $length, $min);
        }

        if ($max > 0 && $length > $max) {
            return sprintf('generated alt text is %d characters, above the configured maximum of %d.', $length, $max);
        }

        return null;
    }

    public function write(int $metadataUid, string $description): void
    {
        // The DataHandler keeps state per run and is not reusable, so it is created fresh for every record. That
        // also keeps a failure attributable to one image.
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['sys_file_metadata' => [$metadataUid => ['alternative' => $description]]], []);
        $dataHandler->process_datamap();

        if ($dataHandler->errorLog !== []) {
            throw new AltTextPersistenceException(implode(' | ', $dataHandler->errorLog), 1797253398);
        }
    }

    /**
     * The DataHandler refuses to work without an authenticated backend user. The command line application sets up
     * a user object but never logs it in, and a command tester bypasses the application entirely, so both cases are
     * covered here.
     */
    public function ensureBackendContext(): void
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if (!$backendUser instanceof BackendUserAuthentication || !is_array($backendUser->user ?? null)) {
            Bootstrap::initializeBackendUser(CommandLineUserAuthentication::class);
            Bootstrap::initializeBackendAuthentication();
        }

        // The DataHandler resolves TCA labels through the language service.
        if (!($GLOBALS['LANG'] ?? null) instanceof LanguageService) {
            $GLOBALS['LANG'] = $this->languageServiceFactory->createFromUserPreferences($GLOBALS['BE_USER']);
        }
    }
}
