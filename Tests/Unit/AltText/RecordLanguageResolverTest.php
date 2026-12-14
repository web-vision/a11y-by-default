<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\AltText;

use FGTCLB\A11yByDefault\AltText\RecordLanguageResolver;
use FGTCLB\A11yByDefault\Configuration\FeatureToggles;
use FGTCLB\A11yByDefault\Configuration\PhpExtensionAvailability;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class RecordLanguageResolverTest extends UnitTestCase
{
    private function siteLanguage(int $languageId): SiteLanguage
    {
        $language = $this->createMock(SiteLanguage::class);
        $language->method('getLanguageId')->willReturn($languageId);

        return $language;
    }

    /**
     * FeatureToggles is final, so the real service is built around a mocked
     * ExtensionConfiguration instead of being mocked itself.
     *
     * @param array<string, mixed> $config
     */
    private function extConfig(array $config = []): FeatureToggles
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->with('a11y_by_default')->willReturn($config);

        return new FeatureToggles($extensionConfiguration, $this->createStub(PhpExtensionAvailability::class));
    }

    #[Test]
    public function resolvesLanguageViaThePageIdWhenAPidIsGiven(): void
    {
        $language = $this->siteLanguage(1);
        $site = $this->createMock(Site::class);
        $site->expects($this->once())->method('getLanguageById')->with(1)->willReturn($language);

        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->expects($this->once())->method('getSiteByPageId')->with(42)->willReturn($site);
        $siteFinder->expects($this->never())->method('getAllSites');

        $resolver = new RecordLanguageResolver($siteFinder, $this->extConfig());

        $this->assertSame($language, $resolver->resolve(1, 42));
    }

    #[Test]
    public function fallsBackToTheFirstConfiguredSiteWhenNoPidIsGiven(): void
    {
        $language = $this->siteLanguage(0);
        $site = $this->createMock(Site::class);
        $site->method('getLanguageById')->with(0)->willReturn($language);

        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->expects($this->never())->method('getSiteByPageId');
        $siteFinder->expects($this->once())->method('getAllSites')->willReturn(['fes-de' => $site]);

        $resolver = new RecordLanguageResolver($siteFinder, $this->extConfig());

        $this->assertSame($language, $resolver->resolve(0, 0));
    }

    /**
     * sys_file_metadata has no page context, so the AJAX wizard hits this
     * path on every save on a multi-site install -- without the setting, it
     * always resolved the first configured site's language, regardless of
     * which site the record actually belongs to.
     */
    #[Test]
    public function usesTheConfiguredDefaultSiteWhenNoPidIsGiven(): void
    {
        $language = $this->siteLanguage(0);
        $configuredSite = $this->createMock(Site::class);
        $configuredSite->method('getLanguageById')->with(0)->willReturn($language);

        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->expects($this->never())->method('getSiteByPageId');
        $siteFinder->expects($this->once())
            ->method('getSiteByIdentifier')
            ->with('fes-de')
            ->willReturn($configuredSite);
        $siteFinder->expects($this->never())->method('getAllSites');

        $resolver = new RecordLanguageResolver($siteFinder, $this->extConfig(['defaultSite' => 'fes-de']));

        $this->assertSame($language, $resolver->resolve(0, 0));
    }

    #[Test]
    public function fallsBackToTheFirstSiteWhenTheConfiguredDefaultSiteDoesNotExist(): void
    {
        $language = $this->siteLanguage(0);
        $firstSite = $this->createMock(Site::class);
        $firstSite->method('getLanguageById')->with(0)->willReturn($language);

        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->method('getSiteByIdentifier')->willThrowException(new SiteNotFoundException('site not found', 1797253446));
        $siteFinder->expects($this->once())->method('getAllSites')->willReturn(['fes-de' => $firstSite]);

        $resolver = new RecordLanguageResolver($siteFinder, $this->extConfig(['defaultSite' => 'does-not-exist']));

        $this->assertSame($language, $resolver->resolve(0, 0));
    }

    #[Test]
    public function usesAnExplicitlyGivenSiteInsteadOfResolvingOne(): void
    {
        $language = $this->siteLanguage(2);
        $site = $this->createMock(Site::class);
        $site->method('getLanguageById')->with(2)->willReturn($language);

        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->expects($this->never())->method('getSiteByPageId');
        $siteFinder->expects($this->never())->method('getAllSites');

        $resolver = new RecordLanguageResolver($siteFinder, $this->extConfig());

        $this->assertSame($language, $resolver->resolve(2, 42, $site));
    }

    #[Test]
    public function resolvesTheSitesDefaultLanguageWhenSysLanguageUidIsMinusOne(): void
    {
        $defaultLanguage = $this->siteLanguage(0);
        $resolvedLanguage = $this->siteLanguage(0);

        $site = $this->createMock(Site::class);
        $site->method('getDefaultLanguage')->willReturn($defaultLanguage);
        $site->expects($this->once())->method('getLanguageById')->with(0)->willReturn($resolvedLanguage);

        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->method('getSiteByPageId')->willReturn($site);

        $resolver = new RecordLanguageResolver($siteFinder, $this->extConfig());

        $this->assertSame($resolvedLanguage, $resolver->resolve(-1, 42));
    }

    #[Test]
    public function returnsNullWhenNoSiteCanBeFoundForThePageId(): void
    {
        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->method('getSiteByPageId')->willThrowException(new SiteNotFoundException('site not found', 1797253447));

        $resolver = new RecordLanguageResolver($siteFinder, $this->extConfig());

        $this->assertNull($resolver->resolve(0, 42));
    }

    #[Test]
    public function returnsNullWhenNoSiteIsConfiguredAtAllForTheFallback(): void
    {
        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn([]);

        $resolver = new RecordLanguageResolver($siteFinder, $this->extConfig());

        $this->assertNull($resolver->resolve(0, 0));
    }

    #[Test]
    public function returnsNullWhenTheLanguageIdIsUnknownOnTheSite(): void
    {
        $site = $this->createMock(Site::class);
        $site->method('getLanguageById')->willThrowException(new \InvalidArgumentException('', 1522960188));

        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->method('getSiteByPageId')->willReturn($site);

        $resolver = new RecordLanguageResolver($siteFinder, $this->extConfig());

        $this->assertNull($resolver->resolve(5, 42));
    }
}
