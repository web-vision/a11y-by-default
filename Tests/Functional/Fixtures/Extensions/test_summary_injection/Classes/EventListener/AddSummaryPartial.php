<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Fixtures\Extensions\test_summary_injection\Classes\EventListener;

use FGTCLB\A11yByDefault\Event\ViewHelpers\ModifyInjectVariablesViewHelperEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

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
