<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\AltText;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;

final class RecordLanguageResolver
{
    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly FeatureToggles $featureToggles,
    ) {}

    /**
     * Resolves the `sys_language_uid` to the site language a record belongs to. The page (when the record has one,
     * like `sys_file_reference`) resolves the owning site precisely. Without it (`sys_file_metadata` has no page
     * context) the `defaultSite` setting applies, and only then the first configured site, which is correct for
     * single-site installations only. An explicit site bypasses both.
     */
    public function resolve(int $sysLanguageUid, int $pid = 0, ?Site $explicitSite = null): ?SiteLanguage
    {
        $site = $explicitSite ?? $this->resolveSite($pid);
        if ($site === null) {
            return null;
        }

        $languageId = $sysLanguageUid === -1 ? $site->getDefaultLanguage()->getLanguageId() : $sysLanguageUid;

        try {
            return $site->getLanguageById($languageId);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    private function resolveSite(int $pid): ?Site
    {
        try {
            if ($pid > 0) {
                return $this->siteFinder->getSiteByPageId($pid);
            }

            return $this->resolveConfiguredDefaultSite() ?? $this->resolveFirstSite();
        } catch (SiteNotFoundException) {
            return null;
        }
    }

    private function resolveConfiguredDefaultSite(): ?Site
    {
        $identifier = $this->featureToggles->vision()->defaultSite;
        if ($identifier === '') {
            return null;
        }

        try {
            return $this->siteFinder->getSiteByIdentifier($identifier);
        } catch (SiteNotFoundException) {
            // A stale setting must not break every record without a page: the first site keeps the wizard usable.
            return null;
        }
    }

    private function resolveFirstSite(): ?Site
    {
        $sites = $this->siteFinder->getAllSites();

        return $sites === [] ? null : reset($sites);
    }
}
