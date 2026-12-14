<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\FileName;

use FGTCLB\A11yByDefault\FileName\FileNameConventionMatch;
use FGTCLB\A11yByDefault\FileName\FileNameConventionPattern;
use FGTCLB\A11yByDefault\FileName\FileNameWarningMessageFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FileNameWarningMessageFactoryTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    #[Test]
    #[DataProvider('patterns')]
    public function buildsAStorableWarningFromTheLabelWithTheFileNameAsPlaceholder(FileNameConventionPattern $pattern): void
    {
        $message = (new FileNameWarningMessageFactory())->createWarning('IMG_4711.jpg', new FileNameConventionMatch($pattern));

        $this->assertSame(ContextualFeedbackSeverity::WARNING, $message->getSeverity());
        $this->assertTrue($message->isSessionMessage());
        $this->assertSame('Image file name warning', $message->getTitle());
        $this->assertStringContainsString('IMG_4711.jpg', $message->getMessage());
        $this->assertStringNotContainsString('%s', $message->getMessage());
    }

    /**
     * @return \Generator<string, array{FileNameConventionPattern}>
     */
    public static function patterns(): \Generator
    {
        foreach (FileNameConventionPattern::cases() as $pattern) {
            yield $pattern->value => [$pattern];
        }
    }
}
