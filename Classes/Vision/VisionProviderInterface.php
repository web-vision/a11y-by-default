<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Vision;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * A vision model that describes images. Every implementation is collected by the {@see VisionServiceFactory}
 * through the tag below, so a further provider needs nothing but its class.
 */
#[AutoconfigureTag(VisionProviderInterface::TAG)]
interface VisionProviderInterface
{
    public const TAG = 'a11y_by_default.vision_provider';

    public function describeImage(string $imageData, string $mimeType, string $prompt): ImageDescriptionResult;

    public function isAvailable(): bool;

    public function getProviderName(): string;
}
