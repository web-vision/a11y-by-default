<?php

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use FGTCLB\A11yByDefault\EventListener\SkipRequiredAlternativeForDecorativeReference;
use FGTCLB\FileRequiredAttributes\Event\PostRequiredFieldCheckEvent;
use TYPO3\CMS\Core\Information\Typo3Version;

return static function (ContainerConfigurator $containerConfigurator): void {
    $majorVersion = (new Typo3Version())->getMajorVersion();
    $services = $containerConfigurator->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure()
        ->private();

    // Only the implementation matching the running core major version is
    // registered; each one self-aliases to its interface via #[AsAlias],
    // the same mechanism TYPO3 core itself uses (e.g. ServerRequestFactory).
    $services->load(
        sprintf('FGTCLB\\A11yByDefault\\Core%d\\', $majorVersion),
        sprintf(__DIR__ . '/../Core%d/', $majorVersion),
    );

    // fgtclb/file-required-attributes is only suggested: a listener for an event class that does not exist
    // would break the container build.
    if (class_exists(PostRequiredFieldCheckEvent::class)) {
        $services->set(SkipRequiredAlternativeForDecorativeReference::class)
            ->tag('event.listener', [
                'identifier' => 'a11y-by-default/skip-required-alternative-for-decorative-reference',
                'event' => PostRequiredFieldCheckEvent::class,
            ]);
    }
};
