<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast\Measurement;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final readonly class LineMeasurement
{
    public function __construct(
        public float $worst,
        public float $best,
        public float $failShare,
        public int $strips,
    ) {}
}
