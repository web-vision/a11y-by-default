<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\EventListener;

use FGTCLB\A11yByDefault\Event\ViewHelpers\ModifyInjectVariablesViewHelperEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Page\PageRenderer;

/**
 * Adds the list of the findings for editors to the details of the summaries of the page module. The summary
 * renders the place only for users of the accessibility module, so the script and the labels follow that
 * permission.
 */
#[AsEventListener(identifier: 'a11y-by-default/image-findings-summary')]
final class ImageFindingsSummaryListener
{
    public const PLACE = 'pageLayoutSummary';
    public const PARTIAL = 'ImageCheck/Panel';

    public function __construct(
        private readonly PageRenderer $pageRenderer,
    ) {}

    public function __invoke(ModifyInjectVariablesViewHelperEvent $event): void
    {
        if ($event->getIdentifier() !== self::PLACE) {
            return;
        }

        $local = $event->getLocalVariableProvider();
        $partials = $local->get('summaryPartials');
        $partials = is_array($partials) ? $partials : [];
        $partials[] = self::PARTIAL;
        $local->add('summaryPartials', $partials);

        $this->pageRenderer->loadJavaScriptModule('@fgtclb/a11y-by-default/image-findings.js');
        $this->pageRenderer->addInlineLanguageLabelFile('EXT:a11y_by_default/Resources/Private/Language/locallang_imagecheck.xlf');
    }
}
