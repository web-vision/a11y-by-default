<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\Service;

use FGTCLB\A11yByDefault\Service\ClassificationRuleTranslator;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ClassificationRuleTranslatorTest extends UnitTestCase
{
    #[Test]
    public function translateResolvesHintAndDeveloperHintAndKeepsTheResponsibility(): void
    {
        $languageService = $this->createStub(LanguageService::class);
        $languageService->method('sL')->willReturnCallback(
            static fn(string $key): string => 'translated ' . $key,
        );
        $subject = new ClassificationRuleTranslator();

        $result = $subject->translate([
            'a' => ['responsibility' => 'editor', 'hint' => 'LLL:one'],
            'b' => ['responsibility' => 'developer', 'hint' => 'LLL:two', 'developerHint' => 'LLL:three'],
        ], $languageService);

        $this->assertSame([
            'a' => ['responsibility' => 'editor', 'hint' => 'translated LLL:one'],
            'b' => [
                'responsibility' => 'developer',
                'hint' => 'translated LLL:two',
                'developerHint' => 'translated LLL:three',
            ],
        ], $result);
    }

    #[Test]
    public function translateKeepsFurtherFieldsOfARule(): void
    {
        $languageService = $this->createStub(LanguageService::class);
        $languageService->method('sL')->willReturnCallback(
            static fn(string $key): string => 'translated ' . $key,
        );
        $subject = new ClassificationRuleTranslator();

        $result = $subject->translate([
            'a' => ['responsibility' => 'editor', 'hint' => 'LLL:one', 'pageLevel' => true],
        ], $languageService);

        $this->assertSame([
            'a' => ['responsibility' => 'editor', 'hint' => 'translated LLL:one', 'pageLevel' => true],
        ], $result);
    }

    #[Test]
    public function translateReturnsNothingForNoRules(): void
    {
        $subject = new ClassificationRuleTranslator();

        $this->assertSame([], $subject->translate([], $this->createStub(LanguageService::class)));
    }
}
