<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FormEngine\FieldWizard;

use FGTCLB\A11yByDefault\AltText\AltTextAccess;
use FGTCLB\A11yByDefault\AltText\AltTextRecord;
use FGTCLB\A11yByDefault\FormEngine\FormDataValue;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Form\AbstractNode;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;

/**
 * Field wizard of the alternative text. It only offers a suggestion; the editor reads it, corrects it and saves.
 * Registered at the `alternative` field only while AI alt text is switched on, and empty wherever the route behind
 * the button would refuse the record, see {@see AltTextAccess}.
 *
 * FormEngine creates a node per field and sets its data, so the service must not be shared.
 */
#[Autoconfigure(public: true, shared: false)]
final class AiAltTextWizard extends AbstractNode
{
    private const LANGUAGE_FILE = 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_ai.xlf';

    public function __construct(
        private readonly AltTextAccess $access,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function render(): array
    {
        $result = $this->initializeResultArray();
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if (!$backendUser instanceof BackendUserAuthentication) {
            return $result;
        }

        $databaseRow = $this->data['databaseRow'];
        $tableName = (string)$this->data['tableName'];
        $record = new AltTextRecord(
            $tableName,
            (int)($databaseRow['uid'] ?? 0),
            FormDataValue::firstSelectedUid($databaseRow[$tableName === 'sys_file_reference' ? 'uid_local' : 'file'] ?? null),
            (int)($this->data['effectivePid'] ?? 0),
            FormDataValue::firstSelectedUid($databaseRow['sys_language_uid'] ?? 0),
        );

        // A new reference cannot be saved without the alt text it waits for, so the button has to work before the
        // first save, from the file just picked and the page the record will land on. A new page has a NEW... id and
        // a record at the root has none, so the page resolves to 0, which the endpoint refuses: the button would only
        // ever fail, and is left out.
        $isRequestable = $record->isStored()
            || ($tableName === 'sys_file_reference' && $record->fileUid > 0 && $record->pid > 0);
        if (!$isRequestable || !$this->access->isGranted($backendUser, $record)) {
            return $result;
        }

        $recordAttributes = $record->isStored()
            ? ' data-record-uid="' . $record->recordUid . '"'
            : ' data-file-uid="' . $record->fileUid . '"'
                . ' data-pid="' . $record->pid . '"'
                . ' data-language-uid="' . $record->languageUid . '"';

        $targetField = (string)$this->data['parameterArray']['itemFormElName'];
        $id = 'a11y-ai-alt-' . md5($targetField);
        $languageService = $GLOBALS['LANG'];

        $result['html'] = '<div class="form-control-wrap t3js-a11y-ai-alt-text">'
            . '<button type="button" class="btn btn-default t3js-a11y-ai-generate-alt" id="' . $id . '"'
            . ' aria-describedby="' . $id . '-hint ' . $id . '-status"'
            . $recordAttributes
            . ' data-record-table="' . $this->escape($tableName) . '"'
            . ' data-target-field="' . $this->escape($targetField) . '">'
            . $this->escape($languageService->sL(self::LANGUAGE_FILE . ':aiAltText.button'))
            . '</button>'
            . '<p class="form-text" id="' . $id . '-hint">'
            . $this->escape($languageService->sL(self::LANGUAGE_FILE . ':aiAltText.hint'))
            . '</p>'
            . '<p class="form-text" id="' . $id . '-status" role="status" aria-live="polite" data-a11y-ai-status></p>'
            . '<p class="form-text text-danger" role="alert" data-a11y-ai-error></p>'
            . '</div>';

        $result['javaScriptModules'][] = JavaScriptModuleInstruction::create('@fgtclb/a11y-by-default/generate-alt-text.js');

        // Puts the labels into TYPO3.lang, so the messages of the module follow the backend language too. The page
        // renderer reads a file path here, not an LLL reference.
        $result['additionalInlineLanguageLabelFiles'][] = 'EXT:a11y_by_default/Resources/Private/Language/locallang_ai.xlf';

        return $result;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
