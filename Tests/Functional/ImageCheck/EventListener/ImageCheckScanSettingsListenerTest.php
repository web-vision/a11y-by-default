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
 * With the default setting the image data checks replace the image text rules of the page scan, so one defect is
 * not listed twice.
 */
final class ImageCheckScanSettingsListenerTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->get(Router::class)->addRoute(
            'ajax_a11y_by_default_page_issues',
            new Route('/ajax/a11y-by-default/page-issues', ['_identifier' => 'ajax_a11y_by_default_page_issues']),
        );
    }

    #[Test]
    public function replacesEveryImageTextRuleOfThePageScan(): void
    {
        $event = new ModifyScanSettingsEvent(1, new ServerRequest('https://example.com/'));

        $this->get(EventDispatcherInterface::class)->dispatch($event);

        $this->assertArrayHasKey(ImageCheckScanSettingsListener::PROVIDER_IDENTIFIER, $event->getIssueProviders());
        $this->assertSame(
            array_fill_keys(ModifyScanSettingsEvent::REPLACEABLE_RULES, ImageCheckScanSettingsListener::PROVIDER_IDENTIFIER),
            $event->getReplacedRules(),
        );
    }

    #[Test]
    public function limitsTheProviderToTheLanguageOfTheScanAndNamesTheLanguagesOfTheView(): void
    {
        $event = new ModifyScanSettingsEvent(1, new ServerRequest('https://example.com/'), 1, [0, 1]);

        $this->get(EventDispatcherInterface::class)->dispatch($event);

        $url = urldecode($event->getIssueProviders()[ImageCheckScanSettingsListener::PROVIDER_IDENTIFIER]);
        $this->assertMatchesRegularExpression('#[?&]languages=1(&|$)#', $url);
        $this->assertMatchesRegularExpression('#[?&]shown=0,1(&|$)#', $url);
    }

    #[Test]
    public function limitsNothingWithoutALanguageOfTheScanOutsideTheBackendViews(): void
    {
        $event = new ModifyScanSettingsEvent(1, new ServerRequest('https://example.com/'));

        $this->get(EventDispatcherInterface::class)->dispatch($event);

        $url = $event->getIssueProviders()[ImageCheckScanSettingsListener::PROVIDER_IDENTIFIER];
        $this->assertStringNotContainsString('languages=', $url);
        $this->assertStringNotContainsString('shown=', $url);
    }
}
