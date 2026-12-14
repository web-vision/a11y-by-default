<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ContextMenu;

use FGTCLB\A11yByDefault\TextContrast\TextContrastAccess;
use FGTCLB\A11yByDefault\TextContrast\TextContrastLabels;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\ContextMenu\ItemProviders\AbstractProvider;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceFactory;

#[Autoconfigure(public: true)]
final class TextContrastItemProvider extends AbstractProvider
{
    private const ITEM = 'a11yByDefaultTextContrast';

    /**
     * @var array<string, array<string, string>>
     */
    protected $itemsConfiguration = [
        self::ITEM => [
            'type' => 'item',
            'label' => TextContrastLabels::FILE . 'textContrast.contextMenu',
            'iconIdentifier' => 'ext-a11y_by_default-check-accessibility',
            'callbackAction' => 'checkTextContrast',
        ],
    ];

    private ?File $file = null;

    public function __construct(
        private readonly TextContrastAccess $access,
        private readonly ResourceFactory $resourceFactory,
    ) {
        parent::__construct();
    }

    public function canHandle(): bool
    {
        return $this->table === 'sys_file' && $this->access->isEnabled();
    }

    /**
     * Runs after the core file provider (100), so the item ends up below the
     * core's own entries.
     */
    public function getPriority(): int
    {
        return 45;
    }

    /**
     * @param array<string, array<string, mixed>> $items
     * @return array<string, array<string, mixed>>
     */
    public function addItems(array $items): array
    {
        if (!$this->canHandle()) {
            return $items;
        }

        $this->initialize();
        $items += $this->prepareItems($this->itemsConfiguration);

        return $items;
    }

    protected function initialize(): void
    {
        parent::initialize();

        try {
            $object = $this->resourceFactory->retrieveFileOrFolderObject($this->identifier);
        } catch (\Throwable) {
            $object = null;
        }
        $this->file = $object instanceof File ? $object : null;
    }

    protected function canRender(string $itemName, string $type): bool
    {
        if (in_array($itemName, $this->disabledItems, true) || $this->file === null) {
            return false;
        }

        return $this->access->isAnalyzable($this->file)
            && $this->access->mayAnalyze($this->backendUser, $this->file);
    }

    /**
     * @return array<string, string>
     */
    protected function getAdditionalAttributes(string $itemName): array
    {
        return [
            // Without ".js": the core context menu appends it before importing.
            'data-callback-module' => '@fgtclb/a11y-by-default/text-contrast-context-menu',
            'data-file-uid' => (string)($this->file?->getUid() ?? 0),
            'data-dialog-title' => $this->file?->getName() ?? '',
            // The dialog opens in the top frame, which does not have the label file in TYPO3.lang.
            'data-label-close' => $this->label('textContrast.button.close'),
            'data-label-busy' => $this->label('textContrast.button.busy'),
            'data-label-working' => $this->label('textContrast.status.working'),
            'data-label-done' => $this->label('textContrast.status.done'),
            'data-label-error' => $this->label('textContrast.error.unknown'),
        ];
    }

    private function label(string $key): string
    {
        return $this->languageService->sL(TextContrastLabels::FILE . $key);
    }
}
