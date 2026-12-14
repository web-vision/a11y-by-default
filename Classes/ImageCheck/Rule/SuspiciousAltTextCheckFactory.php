<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\Rule;

use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Event\BeforeSuspiciousAltTextConfigurationEvent;
use FGTCLB\A11yByDefault\FileName\FileNameConventionAnalyzer;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The word lists are a developer-tuned heuristic, not an editor setting: changes go through code review like any
 * other code. `default` carries the German values, so records without a resolvable site language behave as
 * before. Further languages come from a site package through {@see BeforeSuspiciousAltTextConfigurationEvent}.
 */
final class SuspiciousAltTextCheckFactory
{
    private const GENERIC_WORDS = [
        'default' => ['bild', 'foto', 'grafik', 'logo', 'icon', 'symbol', 'illustration', 'screenshot', 'bildschirmfoto', 'diagramm', 'piktogramm', 'zeichnung'],
        'de' => ['bild', 'foto', 'grafik', 'logo', 'icon', 'symbol', 'illustration', 'screenshot', 'bildschirmfoto', 'diagramm', 'piktogramm', 'zeichnung'],
        'en' => ['image', 'picture', 'icon', 'symbol', 'illustration', 'screenshot', 'diagram', 'pictogram', 'drawing', 'photo', 'graphic', 'logo'],
    ];

    private const REDUNDANT_PREFIXES = [
        'default' => ['bild von', 'foto von', 'grafik:', 'abbildung'],
        'de' => ['bild von', 'foto von', 'grafik:', 'abbildung'],
        'en' => ['image of', 'photo of', 'picture of', 'graphic:', 'illustration of'],
    ];

    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly FeatureToggles $featureToggles,
        private readonly FileNameConventionAnalyzer $analyzer,
    ) {}

    public function create(): SuspiciousAltTextCheck
    {
        /** @var BeforeSuspiciousAltTextConfigurationEvent $event */
        $event = $this->eventDispatcher->dispatch(
            new BeforeSuspiciousAltTextConfigurationEvent(self::GENERIC_WORDS, self::REDUNDANT_PREFIXES),
        );

        return new SuspiciousAltTextCheck(
            $this->analyzer,
            $event->getGenericWords(),
            $event->getRedundantPrefixes(),
            max(1, $this->featureToggles->suspiciousAltTextMinLength()),
        );
    }
}
