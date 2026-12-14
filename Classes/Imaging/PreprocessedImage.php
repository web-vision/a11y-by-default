<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Imaging;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Data and MIME type of an image that is ready to be sent to a vision API. The two belong together because
 * preprocessing may change the type, and a caller must never pair the new bytes with the original type.
 */
#[Exclude]
final readonly class PreprocessedImage
{
    public function __construct(
        public string $data,
        public string $mimeType,
    ) {}
}
