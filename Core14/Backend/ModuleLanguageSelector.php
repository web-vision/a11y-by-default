<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Core14\Backend;

use FGTCLB\A11yByDefault\Backend\ModuleLanguage;
use FGTCLB\A11yByDefault\Backend\ModuleLanguageSelection;
use FGTCLB\A11yByDefault\Backend\ModuleLanguageSelectorInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Backend\Context\PageContext;
use TYPO3\CMS\Backend\Context\PageContextFactory;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;

#[AsAlias(ModuleLanguageSelectorInterface::class)]
final class ModuleLanguageSelector implements ModuleLanguageSelectorInterface
{
    public function __construct(
        private readonly PageContextFactory $pageContextFactory,
        private readonly ComponentFactory $componentFactory,
        private readonly IconFactory $iconFactory,
        private readonly UriBuilder $uriBuilder,
    ) {}

    public function resolve(ServerRequestInterface $request, int $pageId): ModuleLanguageSelection
    {
        // The module has the page tree, so the page context is normally in the request already; it carries the
        // selection of the user, which the page module and the other page modules share.
        $site = $request->getAttribute('site');
        if (!$site instanceof SiteInterface) {
            return ModuleLanguageSelection::resolve([$this->languageWithoutSite()], 0);
        }

        $pageContext = $request->getAttribute('pageContext');
        if (!$pageContext instanceof PageContext || $pageContext->pageId !== $pageId) {
            $pageContext = $this->pageContextFactory->createFromRequest($request, $pageId, $GLOBALS['BE_USER']);
        }

        $default = $pageContext->site->getDefaultLanguage();
        $offered = [new ModuleLanguage(0, $default->getTitle(), $default->getFlagIdentifier())];
        foreach ($pageContext->languageInformation->languageItems as $item) {
            if ($item->getLanguageId() > 0 && $item->isExisting() && $item->siteLanguage->isEnabled()) {
                $offered[] = new ModuleLanguage($item->getLanguageId(), $item->getTitle(), $item->getFlagIdentifier());
            }
        }

        return ModuleLanguageSelection::resolve($offered, $pageContext->getPrimaryLanguageId());
    }

    private function languageWithoutSite(): ModuleLanguage
    {
        $title = $GLOBALS['LANG']->sL('LLL:EXT:backend/Resources/Private/Language/locallang_layout.xlf:m_default');

        return new ModuleLanguage(0, $title, 'flags-multiple');
    }

    public function moduleUri(int $pageId, int $languageId): UriInterface
    {
        return $this->uriBuilder->buildUriFromRoute('web_a11y_by_default', ['id' => $pageId, 'languages' => [$languageId]]);
    }

    public function addToDocHeader(
        ModuleTemplate $moduleTemplate,
        ModuleLanguageSelection $selection,
        int $pageId,
        LanguageService $languageService,
    ): void {
        $dropDown = $this->componentFactory->createDropDownButton()
            ->setLabel($languageService->sL('core.core:labels.language'))
            ->setShowLabelText(true)
            ->setShowActiveLabelText(true);
        foreach ($selection->offered as $language) {
            $dropDown->addItem(
                $this->componentFactory->createDropDownRadio()
                    ->setHref((string)$this->moduleUri($pageId, $language->id))
                    ->setLabel($language->title)
                    ->setIcon($this->iconFactory->getIcon($language->flagIdentifier))
                    ->setActive($language->id === $selection->selectedId),
            );
        }
        $moduleTemplate->getDocHeaderComponent()->setLanguageSelector($dropDown);
    }
}
