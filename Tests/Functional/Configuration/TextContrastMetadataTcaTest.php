<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class TextContrastMetadataTcaTest extends FunctionalTestCase
{
    private const FIELD = 'tx_a11ybydefault_text_contrast';

    protected array $testExtensionsToLoad = [
        'a11y_by_default',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'a11y_by_default' => ['features' => ['textContrast' => '1']],
        ],
    ];

    /**
     * @return list<string>
     */
    private function showitemFields(string $type): array
    {
        $fields = [];
        foreach (explode(',', (string)($GLOBALS['TCA']['sys_file_metadata']['types'][$type]['showitem'] ?? '')) as $item) {
            $fields[] = trim(explode(';', $item)[0]);
        }

        return $fields;
    }

    #[Test]
    public function columnIsAUserField(): void
    {
        $config = $GLOBALS['TCA']['sys_file_metadata']['columns'][self::FIELD]['config'] ?? [];

        $this->assertSame('user', $config['type'] ?? null);
        $this->assertSame('a11yByDefaultTextContrast', $config['renderType'] ?? null);
    }

    #[Test]
    public function imageTypeShowsItBeforeTheAltText(): void
    {
        $fields = $this->showitemFields('2');

        $this->assertContains(self::FIELD, $fields);
        $this->assertContains('alternative', $fields);
        $this->assertSame(array_search('alternative', $fields, true) - 1, array_search(self::FIELD, $fields, true));
    }

    #[Test]
    public function catchAllTypeDoesNotShowIt(): void
    {
        $this->assertNotContains(self::FIELD, $this->showitemFields('1'));
    }

    #[Test]
    public function needsNoDatabaseColumn(): void
    {
        $columns = $this->get(ConnectionPool::class)
            ->getConnectionForTable('sys_file_metadata')
            ->createSchemaManager()
            ->listTableColumns('sys_file_metadata');

        $this->assertArrayHasKey('alternative', $columns);
        $this->assertArrayNotHasKey(self::FIELD, $columns);
    }
}
