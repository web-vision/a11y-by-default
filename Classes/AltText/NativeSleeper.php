<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\AltText;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(Sleeper::class)]
final class NativeSleeper implements Sleeper
{
    public function sleep(int $seconds): void
    {
        sleep($seconds);
    }
}
