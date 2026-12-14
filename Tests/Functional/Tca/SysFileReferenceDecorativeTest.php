<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Tca;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class SysFileReferenceDecorativeTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    #[Test]
    public function theColumnIsAnExcludableToggleThatReloadsTheForm(): void
    {
        $column = $GLOBALS['TCA']['sys_file_reference']['columns']['tx_a11ybydefault_decorative'];

        $this->assertSame('check', $column['config']['type']);
        $this->assertSame('checkboxToggle', $column['config']['renderType']);
        $this->assertSame(0, $column['config']['default']);
        $this->assertSame('reload', $column['onChange']);
        // Access to the toggle follows the table, so every editor of a reference submits it.
        $this->assertArrayNotHasKey('exclude', $column);
    }

    #[Test]
    public function theToggleSitsBeforeTheAlternativeTextInThePalette(): void
    {
        $showitem = $GLOBALS['TCA']['sys_file_reference']['palettes']['imageoverlayPalette']['showitem'];

        $this->assertLessThan(
            strpos($showitem, 'alternative'),
            strpos($showitem, 'tx_a11ybydefault_decorative'),
        );
    }

    #[Test]
    public function theAlternativeTextOnlyGetsADisplayConditionAndStaysOptional(): void
    {
        $alternative = $GLOBALS['TCA']['sys_file_reference']['columns']['alternative'];

        $this->assertSame('FIELD:tx_a11ybydefault_decorative:REQ:false', $alternative['displayCond']);
        $this->assertSame('input', $alternative['config']['type']);
        $this->assertSame('prefixLangTitle', $alternative['l10n_mode']);
        $this->assertTrue($alternative['config']['nullable']);
        $this->assertArrayNotHasKey('required', $alternative['config']);
    }

    #[Test]
    public function theDatabaseColumnIsCreatedFromTheTcaAndDefaultsToOff(): void
    {
        $columns = $this->get(ConnectionPool::class)
            ->getConnectionForTable('sys_file_reference')
            ->createSchemaManager()
            ->listTableColumns('sys_file_reference');

        $this->assertArrayHasKey('tx_a11ybydefault_decorative', $columns);
        $this->assertSame(0, (int)$columns['tx_a11ybydefault_decorative']->getDefault());
    }
}
