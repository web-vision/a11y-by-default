<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Core13\Backend;

use FGTCLB\A11yByDefault\Backend\PageModuleLanguagesInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

#[AsAlias(PageModuleLanguagesInterface::class)]
final class PageModuleLanguages implements PageModuleLanguagesInterface
{
    private const PAGE_MODULE = 'web_layout';

    private const LANGUAGE_COMPARISON_VIEW = 2;

    public function visible(ServerRequestInterface $request): ?array
    {
        $moduleData = $request->getAttribute('moduleData');
        // Every backend module carries module data of its own, the module of a11y-by-default too, whose data has
        // no language selection at all.
        if (!$moduleData instanceof ModuleData || $moduleData->getModuleIdentifier() !== self::PAGE_MODULE) {
            return null;
        }

        $language = (int)$moduleData->get('language');
        if ((int)$moduleData->get('function') !== self::LANGUAGE_COMPARISON_VIEW) {
            return [max($language, 0)];
        }

        // The comparison view shows the default language next to the selected one; -1 is its "all languages".
        return match (true) {
            $language === -1 => null,
            $language === 0 => [0],
            default => [0, $language],
        };
    }

    public function comparisonColumns(ServerRequestInterface $request): ?array
    {
        $moduleData = $request->getAttribute('moduleData');
        $site = $request->getAttribute('site');
        if (
            !$moduleData instanceof ModuleData
            || $moduleData->getModuleIdentifier() !== self::PAGE_MODULE
            || (int)$moduleData->get('function') !== self::LANGUAGE_COMPARISON_VIEW
            || !$site instanceof SiteInterface
        ) {
            return null;
        }

        $pageId = (int)($request->getQueryParams()['id'] ?? 0);
        $language = (int)$moduleData->get('language');
        // "All languages" (-1) shows the languages the backend user may access, in the order of the site.
        $candidates = $language === -1
            ? array_map(static fn(SiteLanguage $siteLanguage): int => $siteLanguage->getLanguageId(), $site->getAvailableLanguages($this->backendUser(), false, $pageId))
            : [$language];

        $translated = [];
        foreach (BackendUtility::getExistingPageTranslations($pageId) as $translation) {
            $translated[] = (int)($translation['sys_language_uid'] ?? 0);
        }

        // The default language always has the first column; a translation has one where the page is translated.
        $columns = [0];
        foreach ($candidates as $candidate) {
            if ($candidate > 0 && in_array($candidate, $translated, true)) {
                $columns[] = $candidate;
            }
        }

        return $columns;
    }

    public function comparisonColumnHeadingLevel(): int
    {
        return 2;
    }

    private function backendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }
}
