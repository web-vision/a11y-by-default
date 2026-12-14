<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FileName;

/**
 * A file name the convention rejects. `$counter` is only set when a generic name carries a running number
 * (`bild-1`, `image_02`): the editor sees that several files were given the same non descriptive name.
 */
final readonly class FileNameConventionMatch
{
    public function __construct(
        public FileNameConventionPattern $pattern,
        public ?int $counter = null,
    ) {}
}
