<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Core13\Service;

use FGTCLB\A11yByDefault\Service\ModuleBreadcrumbServiceInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Backend\Template\ModuleTemplate;

#[AsAlias(ModuleBreadcrumbServiceInterface::class)]
final class ModuleBreadcrumbService implements ModuleBreadcrumbServiceInterface
{
    public function setPageBreadcrumb(ModuleTemplate $moduleTemplate, array $pageRecord): void
    {
        $moduleTemplate->getDocHeaderComponent()->setMetaInformation($pageRecord);
    }
}
