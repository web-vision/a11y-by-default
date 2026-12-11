<?php

declare(strict_types=1);

namespace WebVision\A11yByDefault\Tests\Functional\Fixtures\Extensions\test_scan_extension\Classes\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use WebVision\A11yByDefault\Event\ModifyScanSettingsEvent;

#[AsEventListener(identifier: 'test-scan-extension/add-scan-extension')]
final class AddScanExtension
{
    public function __invoke(ModifyScanSettingsEvent $event): void
    {
        $event->addIssueProvider('test', '/test-issues');
        $event->addClassificationRule('test/rule', 'editor', 'Fix the test content.');
        $event->addClassificationRule(
            'test/label-rule',
            'editor',
            'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:hint.area-alt',
        );
        $event->replaceRule('a11y-img-alt-filename', 'test');
    }
}
