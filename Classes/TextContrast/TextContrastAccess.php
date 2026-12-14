<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast;

use FGTCLB\A11yByDefault\Backend\A11yModuleAccess;
use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Resource\FileInterface;

/**
 * One rule set for every entry point (form, panel, file list), so a button
 * never shows where the endpoint behind it would refuse.
 */
final class TextContrastAccess
{
    public function __construct(
        private readonly FeatureToggles $featureToggles,
        private readonly A11yModuleAccess $moduleAccess,
    ) {}

    /**
     * The effective state: the switch and GD, which the measurement cannot do without.
     */
    public function isEnabled(): bool
    {
        return $this->featureToggles->textContrastEnabled();
    }

    /**
     * SVG is excluded because its text is markup, not pixels.
     */
    public function isAnalyzable(FileInterface $file): bool
    {
        $mimeType = $file->getMimeType();

        return str_starts_with($mimeType, 'image/') && $mimeType !== 'image/svg+xml';
    }

    /**
     * The file mount check only bites on a storage the core switched to
     * evaluating permissions while initializing it in a backend request, so a
     * storage that does not is refused rather than trusted (as in
     * AiAltTextController).
     */
    public function mayView(BackendUserAuthentication $backendUser, FileInterface $file): bool
    {
        // Same release as the module: whoever may not see the accessibility results sees no text contrast either.
        if (!$this->moduleAccess->isGranted($backendUser)) {
            return false;
        }
        if ($backendUser->isAdmin()) {
            return true;
        }

        $storage = $file->getStorage();

        return $storage->checkFileActionPermission('read', $file)
            && $storage->getEvaluatePermissions()
            && $storage->isWithinFileMountBoundaries($file);
    }

    /**
     * An analysis costs money and replaces the one stored result every other
     * editor sees, so it counts as changing the file's metadata: the same
     * rule as the core's, which also refuses editMeta on a read-only mount.
     */
    public function mayAnalyze(BackendUserAuthentication $backendUser, FileInterface $file): bool
    {
        if (!$this->mayView($backendUser, $file)) {
            return false;
        }
        if ($backendUser->isAdmin()) {
            return true;
        }

        return $backendUser->check('tables_modify', 'sys_file_metadata')
            && $file->getStorage()->checkFileActionPermission('editMeta', $file);
    }
}
