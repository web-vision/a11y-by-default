<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FormEngine\FieldWizard;

use FGTCLB\A11yByDefault\FormEngine\FormDataValue;
use TYPO3\CMS\Backend\Form\AbstractNode;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;

/**
 * Field wizard of the alternative text. It only offers a suggestion; the editor reads it, corrects it and saves.
 * Registered at the `alternative` field only while AI alt text is switched on.
 */
final class AiAltTextWizard extends AbstractNode
{
    private const LANGUAGE_FILE = 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_ai.xlf';

    /**
     * @return array<string, mixed>
     */
    public function render(): array
    {
        $result = $this->initializeResultArray();

        $databaseRow = $this->data['databaseRow'];
        $tableName = (string)$this->data['tableName'];

        $recordUid = (int)($databaseRow['uid'] ?? 0);
        if ($recordUid > 0) {
            $recordAttributes = ' data-record-uid="' . $recordUid . '"';
        } else {
            // A new reference cannot be saved without the alt text it waits for, so the button has to work before
            // the first save, from the file just picked and the page the record will land on. A new page has a
            // NEW... id and a record at the root has none, so the page resolves to 0, which the endpoint refuses:
            // the button would only ever fail, and is left out.
            $fileUid = $tableName === 'sys_file_reference'
                ? FormDataValue::firstSelectedUid($databaseRow['uid_local'] ?? null)
                : 0;
            $pid = (int)($this->data['effectivePid'] ?? 0);
            if ($fileUid <= 0 || $pid <= 0) {
                return $result;
            }
            $recordAttributes = ' data-file-uid="' . $fileUid . '"'
                . ' data-pid="' . $pid . '"'
                . ' data-language-uid="' . FormDataValue::firstSelectedUid($databaseRow['sys_language_uid'] ?? 0) . '"';
        }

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

        // Puts the labels into TYPO3.lang, so the messages of the module follow the backend language too.
        $result['additionalInlineLanguageLabelFiles'][] = self::LANGUAGE_FILE;

        return $result;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
