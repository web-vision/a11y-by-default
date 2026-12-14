<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\ImageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckInterface;
use FGTCLB\A11yByDefault\ImageCheck\CheckRegistry;
use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\CollectedReference;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\FindingDescriber;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\Json\AccessibilityIssueMapper;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageCheckFinding;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\PageCheckReport;
use FGTCLB\TestImageCheck\DomainImageCheck;
use FGTCLB\TestImageCheck\ForeignImageCheck;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * A check of another extension joins the checks through its interface alone and brings its own labels.
 */
final class ForeignImageCheckTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'a11y_by_default',
        'typo3conf/ext/a11y_by_default/Tests/Functional/Fixtures/Extensions/test_image_check',
    ];

    #[Test]
    public function theCheckOfAnotherExtensionIsCollected(): void
    {
        $identifiers = array_map(
            static fn(CheckInterface $check): string => $check->getIdentifier(),
            $this->get(CheckRegistry::class)->getChecksForScope(CheckScope::FILE),
        );

        $this->assertEqualsCanonicalizing([ForeignImageCheck::IDENTIFIER, DomainImageCheck::IDENTIFIER], $identifiers);
    }

    #[Test]
    public function theDescriberUsesTheLabelFileOfTheCheck(): void
    {
        $description = $this->get(FindingDescriber::class)->describe(
            $this->checkResult(ForeignImageCheck::IDENTIFIER),
            $this->get(LanguageServiceFactory::class)->create('default'),
        );

        $this->assertSame('The image of the foreign check is wrong', $description);
    }

    #[Test]
    public function theDescriberUsesATranslationDomainOfTheCheck(): void
    {
        $this->requireTranslationDomains();

        $description = $this->get(FindingDescriber::class)->describe(
            $this->checkResult(DomainImageCheck::IDENTIFIER),
            $this->get(LanguageServiceFactory::class)->create('default'),
        );

        $this->assertSame('The image of the domain check is wrong', $description);
    }

    #[Test]
    public function aTranslationDomainFallsBackToTheBuiltInTextsOnTypo3Thirteen(): void
    {
        if ((new Typo3Version())->getMajorVersion() >= 14) {
            $this->markTestSkipped('Translation domains resolve on TYPO3 14.');
        }

        $description = $this->get(FindingDescriber::class)->describe(
            $this->checkResult(DomainImageCheck::IDENTIFIER),
            $this->get(LanguageServiceFactory::class)->create('default'),
        );

        $this->assertSame('Check "domain-image" reported an issue', $description);
    }

    #[Test]
    public function theDescriberStillFindsTheLabelsOfTheExtensionForBuiltInChecks(): void
    {
        $description = $this->get(FindingDescriber::class)->describe(
            $this->checkResult('missing-alt-text'),
            $this->get(LanguageServiceFactory::class)->create('default'),
        );

        $this->assertSame('Alt text is missing', $description);
    }

    #[Test]
    public function theMapperUsesTheOwnDescriptionAndFallsBackForAMissingHelpKey(): void
    {
        $issues = $this->map($this->checkResult(ForeignImageCheck::IDENTIFIER));

        $this->assertSame('image-check/foreign-image', $issues[0]['id']);
        $this->assertSame('The image of the foreign check is wrong', $issues[0]['description']);
        // The label file of the fixture has no `issue.help.foreign-image`.
        $this->assertSame('Image needs editorial attention', $issues[0]['help']);
    }

    private function requireTranslationDomains(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 14) {
            $this->markTestSkipped('Translation domains need TYPO3 14.');
        }
    }

    private function checkResult(string $identifier): CheckResult
    {
        return new CheckResult($identifier, 1, 1, CheckScope::FILE, CheckSeverity::WARNING, 'm');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function map(CheckResult $result): array
    {
        $file = $this->createMock(File::class);
        $file->method('getName')->willReturn('dummy.jpg');
        $fileReference = $this->createMock(FileReference::class);
        $fileReference->method('getOriginalFile')->willReturn($file);
        $fileReference->method('getAlternative')->willReturn('');
        $finding = new PageCheckFinding(
            new CollectedReference($fileReference, 10, 'Teaser', 'Image', 0, false, 'tt_content', 10, null),
            $result,
        );

        return $this->get(AccessibilityIssueMapper::class)->map(
            new PageCheckReport(1, [$finding], true, false),
            $this->get(LanguageServiceFactory::class)->create('default'),
        );
    }
}
