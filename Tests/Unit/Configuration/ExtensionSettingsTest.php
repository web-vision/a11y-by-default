<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\Configuration;

use FGTCLB\A11yByDefault\Configuration\ExtensionSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ExtensionSettingsTest extends UnitTestCase
{
    /**
     * @param array<mixed> $configuration
     */
    #[Test]
    #[DataProvider('workspacesProvider')]
    public function workspacesFollowTheirSwitch(array $configuration, bool $expected): void
    {
        $this->assertSame($expected, ExtensionSettings::fromArray($configuration)->workspaces);
    }

    public static function workspacesProvider(): \Generator
    {
        yield 'never saved' => [
            'configuration' => [],
            'expected' => false,
        ];
        yield 'switched off' => [
            'configuration' => ['features' => ['workspaces' => '0']],
            'expected' => false,
        ];
        yield 'switched on' => [
            'configuration' => ['features' => ['workspaces' => '1']],
            'expected' => true,
        ];
    }
}
