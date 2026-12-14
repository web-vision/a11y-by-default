<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\FindingDescriber;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FindingDescriberTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'a11y_by_default',
    ];

    /**
     * @param array<string, mixed>|null $details
     */
    private function describe(string $identifier, ?array $details = null): string
    {
        return $this->get(FindingDescriber::class)->describe(
            new CheckResult($identifier, 1, 1, CheckScope::REFERENCE, CheckSeverity::WARNING, 'm', $details),
            $this->get(LanguageServiceFactory::class)->create('default'),
        );
    }

    #[Test]
    public function describesEverySuspiciousPatternIncludingThePrefix(): void
    {
        $this->assertSame(
            'Alt text is not meaningful: redundant introduction "image of", very short',
            $this->describe('suspicious-alt-text', ['patterns' => ['redundant-prefix', 'too-short'], 'prefix' => 'image of'])
        );
    }

    #[Test]
    public function fallsBackForUnknownChecks(): void
    {
        $this->assertSame('Check "vendor-custom" reported an issue', $this->describe('vendor-custom'));
    }

    #[Test]
    public function translatesAKnownCheck(): void
    {
        $this->assertSame('Alt text is missing', $this->describe('missing-alt-text'));
    }
}
