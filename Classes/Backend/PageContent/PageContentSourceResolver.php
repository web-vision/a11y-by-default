<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend\PageContent;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Routing\PreviewUriBuilder;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\VisibilityAspect;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Decides whether a page has content of its own that the scan can check, for the page module and the accessibility
 * module alike. A page without frontend is one the core offers no preview for (a folder, a spacer, a page deleted in
 * the workspace) or one of a page type the installation does not know, such as the recycler removed in TYPO3 13. In a
 * workspace the workspace version of the page decides.
 */
#[Autoconfigure(public: true)]
final class PageContentSourceResolver
{
    public function __construct(
        private readonly Context $context,
        private readonly LinkService $linkService,
        private readonly TcaSchemaFactory $tcaSchemaFactory,
        private readonly PageLinkFieldInterface $pageLinkField,
        private readonly ShortcutModesInterface $shortcutModes,
        private readonly ShortcutTargetResolverInterface $shortcutTargetResolver,
    ) {}

    public function resolve(int $pageId): PageContentSource
    {
        $page = $pageId > 0 ? BackendUtility::getRecordWSOL('pages', $pageId) : null;
        // A page that does not exist is left to the callers, which already handle it.
        if ($page === null) {
            return new PageContentSource(PageContentKind::OwnContent);
        }

        $doktype = (int)($page['doktype'] ?? 0);
        if (!PreviewUriBuilder::create($page)->isPreviewable() || !$this->tcaSchemaFactory->get('pages')->hasSubSchema((string)$doktype)) {
            return new PageContentSource(PageContentKind::NoFrontend);
        }

        return match (true) {
            $doktype === PageRepository::DOKTYPE_SHORTCUT => $this->shortcut($page),
            $doktype === PageRepository::DOKTYPE_MOUNTPOINT && (bool)($page['mount_pid_ol'] ?? false) => new PageContentSource(
                PageContentKind::MountPoint,
                $this->existingPageId((int)($page['mount_pid'] ?? 0)),
            ),
            $doktype === PageRepository::DOKTYPE_LINK => $this->link($page),
            default => new PageContentSource(PageContentKind::OwnContent),
        };
    }

    /**
     * The target as the frontend resolves it: from the selected page or the shortcut itself, without hidden pages,
     * folders and spacers, following chains of shortcuts.
     *
     * @param array<string, mixed> $page
     */
    private function shortcut(array $page): PageContentSource
    {
        $shortcutMode = (int)($page['shortcut_mode'] ?? PageRepository::SHORTCUT_MODE_NONE);
        if ($this->shortcutModes->isRandomSubpage($shortcutMode)) {
            return new PageContentSource(PageContentKind::ShortcutToRandomSubpage);
        }

        // The backend finds hidden pages, the frontend a visitor sees does not. A new repository, as it takes the
        // workspace and the visibility from the context once, when it is created.
        $context = clone $this->context;
        $context->setAspect('visibility', new VisibilityAspect());
        $pageRepository = GeneralUtility::makeInstance(PageRepository::class, $context);

        return new PageContentSource(PageContentKind::Shortcut, $this->shortcutTargetResolver->resolveTarget($pageRepository, $page));
    }

    /**
     * @param array<string, mixed> $page
     */
    private function link(array $page): PageContentSource
    {
        $link = $this->pageLinkField->linkOf($page);
        if ($link === '') {
            return new PageContentSource(PageContentKind::Link, null, new PageLinkTarget(PageLinkType::None));
        }

        try {
            $resolved = $this->linkService->resolve($link);
        } catch (\Exception) {
            // Not resolvable, e.g. a link handler that is not installed; the core also throws undeclared runtime
            // exceptions here. The stored link is named as it is.
            $resolved = [];
        }

        $type = (string)($resolved['type'] ?? '');
        if ($type === LinkService::TYPE_PAGE && is_int($resolved['pageuid'] ?? null)) {
            return new PageContentSource(
                PageContentKind::Link,
                $this->existingPageId($resolved['pageuid']),
                new PageLinkTarget(PageLinkType::Page, $link),
            );
        }

        return new PageContentSource(PageContentKind::Link, null, match (true) {
            $type === LinkService::TYPE_FILE && ($resolved['file'] ?? null) instanceof FileInterface => new PageLinkTarget(PageLinkType::File, $resolved['file']->getName()),
            $type === LinkService::TYPE_EMAIL && is_string($resolved['email'] ?? null) => new PageLinkTarget(
                PageLinkType::Email,
                (string)preg_replace('/^mailto:/i', '', $resolved['email']),
            ),
            $type === LinkService::TYPE_URL && is_string($resolved['url'] ?? null) => new PageLinkTarget(PageLinkType::Url, $resolved['url']),
            $type === LinkService::TYPE_TELEPHONE && is_string($resolved['telephone'] ?? null) => new PageLinkTarget(
                PageLinkType::Telephone,
                (string)preg_replace('/^tel:/i', '', $resolved['telephone']),
            ),
            default => new PageLinkTarget(PageLinkType::Other, $link),
        });
    }

    private function existingPageId(int $pageId): ?int
    {
        if ($pageId <= 0 || BackendUtility::getRecordWSOL('pages', $pageId) === null) {
            return null;
        }

        return $pageId;
    }
}
