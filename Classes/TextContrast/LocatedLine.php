<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast;

use FGTCLB\A11yByDefault\TextContrast\Measurement\Box;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Rgb;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final readonly class LocatedLine
{
    public function __construct(
        public string $text,
        public Box $box,
        public ?Rgb $claimedColor,
        public bool $isLogo,
    ) {}
}
