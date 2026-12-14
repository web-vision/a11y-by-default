<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend;

/**
 * One language the accessibility module offers for the page it shows.
 */
final readonly class ModuleLanguage
{
    public function __construct(
        public int $id,
        public string $title,
        public string $flagIdentifier,
    ) {}
}
