<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Configuration;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(PhpExtensionAvailability::class)]
final class DefaultPhpExtensionAvailability implements PhpExtensionAvailability
{
    public function isLoaded(string $extension): bool
    {
        return extension_loaded($extension);
    }
}
