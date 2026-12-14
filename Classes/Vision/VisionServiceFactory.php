<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Vision;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Exception\StructuredOutputNotSupportedException;
use FGTCLB\A11yByDefault\Exception\UnknownVisionProviderException;
use FGTCLB\A11yByDefault\Exception\VisionProviderUnavailableException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final class VisionServiceFactory
{
    /**
     * @param iterable<VisionProviderInterface> $providers
     */
    public function __construct(
        #[AutowireIterator(VisionProviderInterface::TAG)]
        private readonly iterable $providers,
        private readonly FeatureToggles $featureToggles,
    ) {}

    /**
     * The configured provider is never substituted. Falling back would silently route images to another service
     * than the integrator chose: with a local Ollama configured for data protection reasons and a leftover cloud
     * API key, customer images would reach a third party without any indication.
     */
    public function getDefault(): VisionProviderInterface
    {
        $name = $this->featureToggles->vision()->provider;

        foreach ($this->providers as $provider) {
            if ($provider->getProviderName() !== $name) {
                continue;
            }
            if (!$provider->isAvailable()) {
                throw new VisionProviderUnavailableException(
                    sprintf(
                        'The configured vision provider "%s" is not available. Check its API key or endpoint URL in the extension configuration.',
                        $name,
                    ),
                    1797253385,
                );
            }

            return $provider;
        }

        throw new UnknownVisionProviderException(
            sprintf('Unknown vision provider "%s" configured in the extension settings.', $name),
            1797253386,
        );
    }

    public function getStructured(): StructuredOutputProviderInterface
    {
        $provider = $this->getDefault();

        if (!$provider instanceof StructuredOutputProviderInterface) {
            throw new StructuredOutputNotSupportedException(
                sprintf('The vision provider "%s" does not support structured answers.', $provider->getProviderName()),
                1797253387,
            );
        }

        return $provider;
    }
}
