<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\AltText;

/**
 * Waits between two attempts. A seam, so a test does not wait.
 */
interface Sleeper
{
    public function sleep(int $seconds): void;
}
