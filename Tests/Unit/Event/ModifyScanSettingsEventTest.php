<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\Event;

use FGTCLB\A11yByDefault\Event\ModifyScanSettingsEvent;
use FGTCLB\A11yByDefault\Exception\InvalidScanSettingException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ModifyScanSettingsEventTest extends UnitTestCase
{
    private ModifyScanSettingsEvent $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new ModifyScanSettingsEvent(42, $this->createMock(ServerRequestInterface::class));
    }

    #[Test]
    public function addIssueProviderOverwritesSameIdentifier(): void
    {
        $this->subject->addIssueProvider('foo', '/first');
        $this->subject->addIssueProvider('foo', '/second');

        $this->assertSame(['foo' => '/second'], $this->subject->getIssueProviders());
    }

    #[Test]
    public function addClassificationRuleStoresDeveloperHintOnlyWhenGiven(): void
    {
        $this->subject->addClassificationRule('foo/a', 'editor', 'hint');
        $this->subject->addClassificationRule('foo/b', 'developer', 'hint', 'dev hint');

        $this->assertSame([
            'foo/a' => ['responsibility' => 'editor', 'hint' => 'hint'],
            'foo/b' => ['responsibility' => 'developer', 'hint' => 'hint', 'developerHint' => 'dev hint'],
        ], $this->subject->getClassificationRules());
    }

    #[Test]
    public function rejectsUnknownResponsibility(): void
    {
        $this->expectException(InvalidScanSettingException::class);
        $this->expectExceptionCode(1797005237);

        $this->subject->addClassificationRule('foo/bar', 'admin', 'hint');
    }

    #[Test]
    public function replaceRuleKeepsTheLastProviderPerRule(): void
    {
        $this->subject->replaceRule('a11y-img-alt-filename', 'first');
        $this->subject->replaceRule('a11y-img-alt-filename', 'second');
        $this->subject->replaceRule('a11y-redundant-img-title', 'first');

        $this->assertSame(
            ['a11y-img-alt-filename' => 'second', 'a11y-redundant-img-title' => 'first'],
            $this->subject->getReplacedRules(),
        );
    }

    #[Test]
    public function rejectsReplacingAnEngineRule(): void
    {
        $this->expectException(InvalidScanSettingException::class);
        $this->expectExceptionCode(1797005238);

        $this->subject->replaceRule('image-alt', 'foo');
    }

    #[Test]
    #[DataProvider('decorativeRuleDataProvider')]
    public function rejectsReplacingARuleAboutDecorativeImages(string $ruleId): void
    {
        $this->expectException(InvalidScanSettingException::class);
        $this->expectExceptionCode(1797005238);

        $this->subject->replaceRule($ruleId, 'foo');
    }

    public static function decorativeRuleDataProvider(): \Generator
    {
        yield 'template ignores the mark' => ['ruleId' => 'a11y-img-decorative-ignored'];
        yield 'empty alt on an unmarked image' => ['ruleId' => 'a11y-img-alt-empty-not-decorative'];
    }

    #[Test]
    public function exposesPageUidAndRequest(): void
    {
        $request = $this->createMock(ServerRequestInterface::class);
        $subject = new ModifyScanSettingsEvent(7, $request);

        $this->assertSame(7, $subject->getPageUid());
        $this->assertSame($request, $subject->getRequest());
    }
}
