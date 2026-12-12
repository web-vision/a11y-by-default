<?php

declare(strict_types=1);

namespace WebVision\A11yByDefault\Tests\Functional\Fixtures\Extensions\test_summary_injection\Classes\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use WebVision\A11yByDefault\Event\ViewHelpers\ModifyInjectVariablesViewHelperEvent;

#[AsEventListener(identifier: 'test-summary-injection/add-summary-partial')]
final class AddSummaryPartial
{
    public function __invoke(ModifyInjectVariablesViewHelperEvent $event): void
    {
        if ($event->getIdentifier() !== 'pageLayoutSummary') {
            return;
        }
        $local = $event->getLocalVariableProvider();
        $partials = $local->get('summaryPartials');
        $local->add('summaryPartials', [...(is_array($partials) ? $partials : []), 'TestSummaryInjection/List']);
        $local->add('testSummaryText', 'Injected <list>');
    }
}
