<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\Service;

use FGTCLB\A11yByDefault\Event\ModifyScanSettingsEvent;
use FGTCLB\A11yByDefault\Service\IssueClassificationService;
use FGTCLB\A11yByDefault\Service\PageContentRecords;
use FGTCLB\A11yByDefault\Service\ScanExtensionCollector;
use FGTCLB\A11yByDefault\Service\ScanExtensions;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ScanExtensionCollectorTest extends UnitTestCase
{
    private IssueClassificationService $classificationService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->classificationService = new IssueClassificationService(
            new PageContentRecords($this->createMock(ConnectionPool::class), new Context(), $this->createMock(SiteFinder::class)),
        );
    }

    #[Test]
    public function mergesEventRulesIntoBuiltInRules(): void
    {
        $result = $this->collect(static function (ModifyScanSettingsEvent $event): void {
            $event->addClassificationRule('foo/bar', 'developer', 'LLL:foo');
        });

        $this->assertSame(['responsibility' => 'developer', 'hint' => 'LLL:foo'], $result->classificationRules['foo/bar']);
        $this->assertSame('editor', $result->classificationRules['image-alt']['responsibility']);
    }

    #[Test]
    public function builtInRulesCannotBeOverridden(): void
    {
        $result = $this->collect(static function (ModifyScanSettingsEvent $event): void {
            $event->addClassificationRule('image-alt', 'developer', 'overridden');
        });

        $this->assertSame(
            $this->classificationService->getClassificationRules()['image-alt'],
            $result->classificationRules['image-alt'],
        );
    }

    #[Test]
    public function exposesProvidersAndReplacedRules(): void
    {
        $result = $this->collect(static function (ModifyScanSettingsEvent $event): void {
            $event->addIssueProvider('foo', '/foo/issues');
            $event->replaceRule('a11y-img-alt-filename', 'foo');
        });

        $this->assertSame(['foo' => '/foo/issues'], $result->issueProviders);
        $this->assertSame(['a11y-img-alt-filename' => 'foo'], $result->replacedRules);
    }

    #[Test]
    public function dropsReplacementsByUnregisteredProviders(): void
    {
        $result = $this->collect(static function (ModifyScanSettingsEvent $event): void {
            $event->addIssueProvider('foo', '/foo/issues');
            $event->replaceRule('a11y-img-alt-filename', 'foo');
            $event->replaceRule('a11y-img-alt-too-short', 'typo');
        });

        $this->assertSame(['a11y-img-alt-filename' => 'foo'], $result->replacedRules);
    }

    #[Test]
    public function passesPageUidAndRequestToListeners(): void
    {
        $request = $this->createMock(ServerRequestInterface::class);
        $seen = [];
        $this->collect(static function (ModifyScanSettingsEvent $event) use (&$seen): void {
            $seen = [$event->getPageUid(), $event->getRequest()];
        }, 5, $request);

        $this->assertSame([5, $request], $seen);
    }

    private function collect(\Closure $listener, int $pageUid = 1, ?ServerRequestInterface $request = null): ScanExtensions
    {
        $dispatcher = new class ($listener) implements EventDispatcherInterface {
            public function __construct(private readonly \Closure $listener) {}

            public function dispatch(object $event): object
            {
                ($this->listener)($event);
                return $event;
            }
        };

        return (new ScanExtensionCollector($dispatcher, $this->classificationService))
            ->collect($pageUid, $request ?? $this->createMock(ServerRequestInterface::class));
    }
}
