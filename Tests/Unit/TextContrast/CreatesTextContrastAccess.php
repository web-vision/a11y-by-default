<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\TextContrast;

use FGTCLB\A11yByDefault\Backend\A11yModuleAccess;
use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Configuration\PhpExtensionAvailability;
use FGTCLB\A11yByDefault\TextContrast\TextContrastAccess;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

/**
 * Builds the access rule with real collaborators where they are plain classes: the feature switch, GD and the
 * module release are the three inputs the tests vary.
 */
trait CreatesTextContrastAccess
{
    protected function createTextContrastAccess(
        bool $switchedOn = true,
        bool $gdLoaded = true,
        bool $moduleGranted = true,
    ): TextContrastAccess {
        $configuration = $this->createStub(ExtensionConfiguration::class);
        $configuration->method('get')->willReturn(['features' => ['textContrast' => $switchedOn ? '1' : '0']]);

        $availability = new class ($gdLoaded) implements PhpExtensionAvailability {
            public function __construct(private readonly bool $gdLoaded) {}

            public function isLoaded(string $extension): bool
            {
                return $this->gdLoaded;
            }
        };

        $moduleProvider = $this->createStub(ModuleProvider::class);
        $moduleProvider->method('accessGranted')->willReturn($moduleGranted);

        return new TextContrastAccess(
            new FeatureToggles($configuration, $availability),
            new A11yModuleAccess($moduleProvider),
        );
    }
}
