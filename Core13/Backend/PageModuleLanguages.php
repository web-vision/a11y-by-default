<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Core13\Backend;

use FGTCLB\A11yByDefault\Backend\PageModuleLanguagesInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Backend\Module\ModuleData;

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
}
