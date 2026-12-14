<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FormEngine;

use TYPO3\CMS\Backend\Form\Container\NoTabsContainer;
use TYPO3\CMS\Backend\Form\Container\TabsContainer;

/**
 * The core containers the findings box is put on, one implementation per supported core major version in
 * `Core13/` and `Core14/`. The containers are subclasses of core classes, so a change of a core class (for example
 * a `final`) only ever touches the implementation of that version.
 */
interface FindingsContainerClassesInterface
{
    /**
     * @return class-string<TabsContainer>
     */
    public function tabsContainer(): string;

    /**
     * @return class-string<NoTabsContainer>
     */
    public function noTabsContainer(): string;
}
