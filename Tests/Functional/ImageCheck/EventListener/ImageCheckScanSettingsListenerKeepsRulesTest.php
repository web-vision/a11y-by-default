<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\ImageCheck\EventListener;

use FGTCLB\A11yByDefault\Event\ModifyScanSettingsEvent;
use FGTCLB\A11yByDefault\ImageCheck\EventListener\ImageCheckScanSettingsListener;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * With `disableBuiltInImageRules` switched off the page scan keeps its image text rules next to the image data
 * checks.
 */
final class ImageCheckScanSettingsListenerKeepsRulesTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'a11y_by_default' => [
                'disableBuiltInImageRules' => '0',
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->get(Router::class)->addRoute(
            'ajax_a11y_by_default_page_issues',
            new Route('/ajax/a11y-by-default/page-issues', ['_identifier' => 'ajax_a11y_by_default_page_issues']),
        );
    }

    #[Test]
    public function keepsTheImageTextRulesOfThePageScan(): void
    {
        $event = new ModifyScanSettingsEvent(1, new ServerRequest('https://example.com/'));

        $this->get(EventDispatcherInterface::class)->dispatch($event);

        $this->assertArrayHasKey(ImageCheckScanSettingsListener::PROVIDER_IDENTIFIER, $event->getIssueProviders());
        $this->assertSame([], $event->getReplacedRules());
    }
}
