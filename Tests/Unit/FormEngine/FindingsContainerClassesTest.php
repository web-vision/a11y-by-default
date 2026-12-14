<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\FormEngine;

use FGTCLB\A11yByDefault\Core13\FormEngine\FindingsContainerClasses as Core13Classes;
use FGTCLB\A11yByDefault\Core14\FormEngine\FindingsContainerClasses as Core14Classes;
use FGTCLB\A11yByDefault\FormEngine\FindingsContainerClassesInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\Container\NoTabsContainer;
use TYPO3\CMS\Backend\Form\Container\TabsContainer;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FindingsContainerClassesTest extends UnitTestCase
{
    /**
     * @return iterable<string, array{FindingsContainerClassesInterface}>
     */
    public static function implementations(): iterable
    {
        yield 'TYPO3 13' => [new Core13Classes()];
        yield 'TYPO3 14' => [new Core14Classes()];
    }

    #[Test]
    #[DataProvider('implementations')]
    public function everyVersionExtendsTheCoreContainers(FindingsContainerClassesInterface $classes): void
    {
        $this->assertTrue(is_subclass_of($classes->tabsContainer(), TabsContainer::class));
        $this->assertTrue(is_subclass_of($classes->noTabsContainer(), NoTabsContainer::class));
    }
}
