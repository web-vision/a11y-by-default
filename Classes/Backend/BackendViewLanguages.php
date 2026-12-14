<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend;

use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Backend\Module\ModuleData;

#[AsAlias(BackendViewLanguagesInterface::class)]
final readonly class BackendViewLanguages implements BackendViewLanguagesInterface
{
    public const ACCESSIBILITY_MODULE = 'web_a11y_by_default';

    public function __construct(
        private PageModuleLanguagesInterface $pageModuleLanguages,
        private ModuleLanguageSelectorInterface $moduleLanguageSelector,
    ) {}

    public function visible(ServerRequestInterface $request): ?array
    {
        $moduleData = $request->getAttribute('moduleData');
        if (!$moduleData instanceof ModuleData || $moduleData->getModuleIdentifier() !== self::ACCESSIBILITY_MODULE) {
            return $this->pageModuleLanguages->visible($request);
        }

        $pageId = (int)($request->getQueryParams()['id'] ?? 0);
        if ($pageId <= 0) {
            return null;
        }

        return [$this->moduleLanguageSelector->resolve($request, $pageId)->selectedId];
    }
}
