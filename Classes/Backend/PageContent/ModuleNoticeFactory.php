<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend\PageContent;

use FGTCLB\A11yByDefault\Backend\ModuleLanguageSelectorInterface;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Builds the notice of the accessibility module for a page that is not scanned. A page that has the content is
 * linked in the module, in the language the module shows, as long as the backend user may see it.
 */
final class ModuleNoticeFactory
{
    public function __construct(
        private readonly ModuleLanguageSelectorInterface $moduleLanguageSelector,
    ) {}

    public function noPageSelected(): ModuleNotice
    {
        return new ModuleNotice('LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:module.noPage');
    }

    public function noAccess(): ModuleNotice
    {
        return new ModuleNotice('LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:module.noAccess');
    }

    public function forPage(PageContentSource $source, int $languageId, BackendUserAuthentication $backendUser): ModuleNotice
    {
        return match ($source->kind) {
            PageContentKind::Shortcut => $this->withTargetPage(
                $source,
                $languageId,
                $backendUser,
                'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:module.shortcut',
                'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:module.shortcut.withoutTarget',
            ),
            PageContentKind::ShortcutToRandomSubpage => new ModuleNotice(
                'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:module.shortcut.randomSubpage',
            ),
            PageContentKind::MountPoint => $this->withTargetPage(
                $source,
                $languageId,
                $backendUser,
                'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:module.mountPoint',
                'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:module.mountPoint.withoutTarget',
            ),
            PageContentKind::Link => $this->link($source, $languageId, $backendUser),
            PageContentKind::NoFrontend, PageContentKind::OwnContent => new ModuleNotice(
                'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:module.noFrontend',
            ),
        };
    }

    private function link(PageContentSource $source, int $languageId, BackendUserAuthentication $backendUser): ModuleNotice
    {
        $link = $source->link ?? new PageLinkTarget(PageLinkType::None);

        return match ($link->type) {
            PageLinkType::Page => $this->withTargetPage(
                $source,
                $languageId,
                $backendUser,
                'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:module.link.page',
                'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:module.link.page.withoutTarget',
            ),
            PageLinkType::File => new ModuleNotice(
                'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:module.link.file',
                [$link->value],
            ),
            PageLinkType::Email => new ModuleNotice(
                'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:module.link.email',
                [$link->value],
            ),
            PageLinkType::Url => new ModuleNotice(
                'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:module.link.url',
                [$link->value],
            ),
            PageLinkType::Telephone => new ModuleNotice(
                'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:module.link.telephone',
                [$link->value],
            ),
            PageLinkType::Other => new ModuleNotice(
                'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:module.link.other',
                [$link->value],
            ),
            PageLinkType::None => new ModuleNotice(
                'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:module.link.none',
            ),
        };
    }

    private function withTargetPage(
        PageContentSource $source,
        int $languageId,
        BackendUserAuthentication $backendUser,
        string $label,
        string $labelWithoutTarget,
    ): ModuleNotice {
        $targetPage = $source->targetPageId !== null
            ? BackendUtility::readPageAccess($source->targetPageId, $backendUser->getPagePermsClause(Permission::PAGE_SHOW))
            : false;
        if (!is_array($targetPage) || $targetPage === [] || $source->targetPageId === null) {
            return new ModuleNotice($labelWithoutTarget);
        }

        return new ModuleNotice(
            $label,
            [],
            (string)$this->moduleLanguageSelector->moduleUri($source->targetPageId, $languageId),
            BackendUtility::getRecordTitle('pages', $targetPage),
        );
    }
}
