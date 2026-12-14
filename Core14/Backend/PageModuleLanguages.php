<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Core14\Backend;

use FGTCLB\A11yByDefault\Backend\PageModuleLanguagesInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Backend\Context\PageContext;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\View\PageViewMode;

#[AsAlias(PageModuleLanguagesInterface::class)]
final class PageModuleLanguages implements PageModuleLanguagesInterface
{
    private const PAGE_MODULE = 'web_layout';

    public function visible(ServerRequestInterface $request): ?array
    {
        $moduleData = $request->getAttribute('moduleData');
        // Every backend module carries module data and a page context of its own, but only the page module has a
        // language selection that decides what is shown.
        $pageContext = $request->getAttribute('pageContext');
        if (
            !$moduleData instanceof ModuleData
            || $moduleData->getModuleIdentifier() !== self::PAGE_MODULE
            || !$pageContext instanceof PageContext
        ) {
            return null;
        }

        $selected = array_values(array_map('intval', $pageContext->selectedLanguageIds));
        if (!$this->isComparisonView($moduleData, $pageContext)) {
            // The layout view shows one language: the selected translation, else the default language.
            return [$pageContext->getPrimaryLanguageId()];
        }

        if (in_array(-1, $selected, true)) {
            return null;
        }

        // The comparison view shows the default language first, whether or not it is part of the selection.
        return in_array(0, $selected, true) ? $selected : [0, ...$selected];
    }

    public function comparisonColumns(ServerRequestInterface $request): ?array
    {
        $moduleData = $request->getAttribute('moduleData');
        $pageContext = $request->getAttribute('pageContext');
        if (
            !$moduleData instanceof ModuleData
            || $moduleData->getModuleIdentifier() !== self::PAGE_MODULE
            || !$pageContext instanceof PageContext
            || !$this->isComparisonView($moduleData, $pageContext)
        ) {
            return null;
        }

        // The default language always has the first column; a selected translation has one where the page is
        // translated.
        $columns = [0];
        foreach ($pageContext->selectedLanguageIds as $selected) {
            $selected = (int)$selected;
            if ($selected > 0 && isset($pageContext->languageInformation->existingTranslations[$selected])) {
                $columns[] = $selected;
            }
        }

        return $columns;
    }

    public function comparisonColumnHeadingLevel(): int
    {
        return 1;
    }

    /**
     * The same rule as the page module: the stored preference counts only where the page has translations and
     * TSconfig does not blind the view; the stored value itself is left as it is.
     */
    private function isComparisonView(ModuleData $moduleData, PageContext $pageContext): bool
    {
        if (PageViewMode::tryFrom((int)$moduleData->get('viewMode')) !== PageViewMode::LanguageComparisonView) {
            return false;
        }
        if ($pageContext->languageInformation->existingTranslations === []) {
            return false;
        }
        $functions = $pageContext->getModuleTsConfig(self::PAGE_MODULE)['menu']['functions'] ?? [];

        return !(is_array($functions)
            && array_key_exists(PageViewMode::LanguageComparisonView->value, $functions)
            && !$functions[PageViewMode::LanguageComparisonView->value]);
    }
}
