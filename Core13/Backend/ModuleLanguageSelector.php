<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Core13\Backend;

use FGTCLB\A11yByDefault\Backend\ModuleLanguage;
use FGTCLB\A11yByDefault\Backend\ModuleLanguageSelection;
use FGTCLB\A11yByDefault\Backend\ModuleLanguageSelectorInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;
use TYPO3\CMS\Core\Versioning\VersionState;

#[AsAlias(ModuleLanguageSelectorInterface::class)]
final class ModuleLanguageSelector implements ModuleLanguageSelectorInterface
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly UriBuilder $uriBuilder,
    ) {}

    public function resolve(ServerRequestInterface $request, int $pageId): ModuleLanguageSelection
    {
        $site = $request->getAttribute('site');
        $moduleData = $request->getAttribute('moduleData');
        $requestedId = $moduleData instanceof ModuleData ? (int)$moduleData->get('language') : 0;
        if (!$site instanceof SiteInterface) {
            return ModuleLanguageSelection::resolve([new ModuleLanguage(
                0,
                $GLOBALS['LANG']->sL('LLL:EXT:backend/Resources/Private/Language/locallang_layout.xlf:m_default'),
                'flags-multiple',
            )], $requestedId);
        }

        $default = $site->getDefaultLanguage();
        $offered = [new ModuleLanguage(0, $default->getTitle(), $default->getFlagIdentifier())];
        $translated = $this->translatedLanguageIds($pageId, (int)$GLOBALS['BE_USER']->workspace);
        foreach ($site->getAvailableLanguages($GLOBALS['BE_USER'], false, $pageId) as $language) {
            if ($language->getLanguageId() > 0 && $language->isEnabled() && in_array($language->getLanguageId(), $translated, true)) {
                $offered[] = new ModuleLanguage($language->getLanguageId(), $language->getTitle(), $language->getFlagIdentifier());
            }
        }

        return ModuleLanguageSelection::resolve($offered, $requestedId);
    }

    public function moduleUri(int $pageId, int $languageId): UriInterface
    {
        return $this->uriBuilder->buildUriFromRoute('web_a11y_by_default', ['id' => $pageId, 'language' => $languageId]);
    }

    public function addToDocHeader(
        ModuleTemplate $moduleTemplate,
        ModuleLanguageSelection $selection,
        int $pageId,
        LanguageService $languageService,
    ): void {
        $menuRegistry = $moduleTemplate->getDocHeaderComponent()->getMenuRegistry();
        $menu = $menuRegistry->makeMenu();
        $menu->setIdentifier('a11yLanguage');
        $menu->setLabel($languageService->sL('LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:labels.language'));
        foreach ($selection->offered as $language) {
            $menu->addMenuItem(
                $menu->makeMenuItem()
                    ->setTitle($language->title)
                    ->setHref((string)$this->moduleUri($pageId, $language->id))
                    ->setActive($language->id === $selection->selectedId),
            );
        }
        $menuRegistry->addMenu($menu);
    }

    /**
     * The translations TYPO3 14.3 offers as well (PageLanguageInformationService::fetchExistingTranslations()):
     * hidden and scheduled ones included, as the preview shows them to backend users, in the workspace of the user.
     *
     * @return list<int>
     */
    private function translatedLanguageIds(int $pageId, int $workspaceId): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new WorkspaceRestriction($workspaceId));
        $result = $queryBuilder
            ->select('*')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('l10n_parent', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->gt('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->executeQuery();
        $languageIds = [];
        while ($row = $result->fetchAssociative()) {
            BackendUtility::workspaceOL('pages', $row, $workspaceId);
            if (is_array($row) && VersionState::tryFrom((int)($row['t3ver_state'] ?? 0)) !== VersionState::DELETE_PLACEHOLDER) {
                $languageIds[] = (int)$row['sys_language_uid'];
            }
        }

        return $languageIds;
    }
}
