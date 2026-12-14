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
 *
 * Each redundant introduction is an optional article, a noun and a connecting word or colon ("Ein Foto von",
 * "The picture shows", "Bild:"). The lists need not match the image rules of the page scan
 * (Build/TypeScript/src/checks/ImageRulesCheck.ts): the page scan only leaves an image to the image data checks when
 * they report a finding for it.
 */
final class SuspiciousAltTextCheckFactory
{
    private const GENERIC_WORDS = [
        'default' => ['bild', 'foto', 'grafik', 'logo', 'icon', 'symbol', 'illustration', 'screenshot', 'bildschirmfoto', 'diagramm', 'piktogramm', 'zeichnung'],
        'de' => ['bild', 'foto', 'grafik', 'logo', 'icon', 'symbol', 'illustration', 'screenshot', 'bildschirmfoto', 'diagramm', 'piktogramm', 'zeichnung'],
        'en' => ['image', 'picture', 'icon', 'symbol', 'illustration', 'screenshot', 'diagram', 'pictogram', 'drawing', 'photo', 'graphic', 'logo'],
    ];

    private const INTRODUCTION_ARTICLES = [
        'de' => ['ein', 'eine', 'das'],
        'en' => ['a', 'an', 'the'],
    ];

    private const INTRODUCTION_NOUNS = [
        'de' => ['foto', 'bild', 'grafik', 'abbildung', 'screenshot'],
        'en' => ['image', 'picture', 'photo', 'graphic', 'screenshot'],
    ];

    private const INTRODUCTION_CONNECTORS = [
        'de' => ['von', 'vom', 'zeigt', ':'],
        'en' => ['of', 'shows', 'showing', ':'],
    ];

    private const FURTHER_REDUNDANT_PREFIXES = [
        'de' => ['abbildung'],
        'en' => ['illustration of'],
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
            new BeforeSuspiciousAltTextConfigurationEvent(self::GENERIC_WORDS, $this->redundantPrefixes()),
        );

        return new SuspiciousAltTextCheck(
            $this->analyzer,
            $event->getGenericWords(),
            $event->getRedundantPrefixes(),
            max(1, $this->featureToggles->suspiciousAltTextMinLength()),
        );
    }

    /**
     * @return array<string, list<string>>
     */
    private function redundantPrefixes(): array
    {
        $prefixes = [];
        foreach (self::INTRODUCTION_NOUNS as $language => $nouns) {
            $list = [];
            foreach (['', ...self::INTRODUCTION_ARTICLES[$language]] as $article) {
                foreach ($nouns as $noun) {
                    foreach (self::INTRODUCTION_CONNECTORS[$language] as $connector) {
                        $list[] = ltrim($article . ' ' . $noun) . ($connector === ':' ? ':' : ' ' . $connector);
                    }
                }
            }
            $prefixes[$language] = [...$list, ...self::FURTHER_REDUNDANT_PREFIXES[$language]];
        }
        $prefixes['default'] = $prefixes['de'];

        return $prefixes;
    }
}
