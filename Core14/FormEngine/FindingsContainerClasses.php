<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Core14\FormEngine;

use FGTCLB\A11yByDefault\FormEngine\FindingsContainerClassesInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(FindingsContainerClassesInterface::class)]
final class FindingsContainerClasses implements FindingsContainerClassesInterface
{
    public function tabsContainer(): string
    {
        return FindingsTabsContainer::class;
    }

    public function noTabsContainer(): string
    {
        return FindingsNoTabsContainer::class;
    }
}
