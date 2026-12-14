<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final readonly class LocatorResult
{
    /**
     * @param list<LocatedLine> $lines
     */
    public function __construct(
        public array $lines,
        public string $provider,
        public string $model,
    ) {}
}
