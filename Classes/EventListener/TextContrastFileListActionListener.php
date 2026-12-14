<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\EventListener;

use FGTCLB\A11yByDefault\TextContrast\TextContrastAccess;
use FGTCLB\A11yByDefault\TextContrast\TextContrastLabels;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Template\Components\Buttons\GenericButton;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Filelist\Event\ProcessFileListActionsEvent;

/**
 * The file list's "…" menu is built by the file list itself and never asks
 * the context menu providers, so TextContrastItemProvider does not reach it.
 * Same rules as there, same dialog.
 *
 * v14 replaced the event's action array with component groups (core #107884);
 * the action goes in through whichever API the running core offers.
 */
#[Autoconfigure(public: true)]
#[AsEventListener(identifier: 'a11y-by-default/text-contrast-file-list-action')]
final class TextContrastFileListActionListener
{
    public const ACTION = 'a11yByDefaultTextContrast';

    public function __construct(
        private readonly TextContrastAccess $access,
        private readonly IconFactory $iconFactory,
        private readonly LanguageServiceFactory $languageServiceFactory,
        private readonly PageRenderer $pageRenderer,
    ) {}

    public function __invoke(ProcessFileListActionsEvent $event): void
    {
        $file = $event->getResource();
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if (!$file instanceof File
            || !$backendUser instanceof BackendUserAuthentication
            || !$this->access->isEnabled()
            || !$this->access->isAnalyzable($file)
            || !$this->access->mayAnalyze($backendUser, $file)
        ) {
            return;
        }

        $button = GeneralUtility::makeInstance(GenericButton::class);
        $button->setLabel($this->languageServiceFactory->createFromUserPreferences($backendUser)->sL(TextContrastLabels::FILE . 'textContrast.contextMenu'));
        $button->setIcon($this->iconFactory->getIcon('ext-a11y_by_default-check-accessibility', IconSize::SMALL));
        // No attribute may end in "title": v12/v13 take the dropdown text from
        // the first title="…" in the rendered button and cut that match out.
        $button->setAttributes([
            'type' => 'button',
            'data-a11y-text-contrast' => (string)$file->getUid(),
            'data-file-name' => $file->getName(),
        ]);

        $this->addAction($event, $button);
        // The dialog opens in the document of the file list; without the file its labels fall back to English.
        $this->pageRenderer->addInlineLanguageLabelFile(TextContrastLabels::PATH);
        $this->pageRenderer->loadJavaScriptModule('@fgtclb/a11y-by-default/text-contrast-file-list.js');
    }

    private function addAction(object $event, GenericButton $button): void
    {
        if (method_exists($event, 'setAction')) {
            $event->setAction($button, self::ACTION);

            return;
        }
        if (method_exists($event, 'getActionItems') && method_exists($event, 'setActionItems')) {
            $items = $event->getActionItems();
            $items[self::ACTION] = $button;
            $event->setActionItems($items);
        }
    }

}
