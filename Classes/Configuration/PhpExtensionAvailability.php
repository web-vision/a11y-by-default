<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Configuration;

/**
 * Asks whether a PHP extension is loaded. Inject this instead of calling `extension_loaded()`, so a test can
 * simulate a missing extension.
 */
interface PhpExtensionAvailability
{
    public function isLoaded(string $extension): bool;
}
