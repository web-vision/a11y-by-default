<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\FormEngine\FieldWizard;

use FGTCLB\A11yByDefault\FormEngine\FieldWizard\AiAltTextWizard;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class AiAltTextWizardTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    private ?object $languageServiceBackup = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->languageServiceBackup = $GLOBALS['LANG'] ?? null;

        $languageService = $this->createMock(LanguageService::class);
        $languageService->method('sL')->willReturnCallback(
            static fn(string $key): string => 'translated:' . substr($key, (int)strrpos($key, ':') + 1)
        );
        $GLOBALS['LANG'] = $languageService;
    }

    protected function tearDown(): void
    {
        $GLOBALS['LANG'] = $this->languageServiceBackup;

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function render(array $overrides = []): array
    {
        $data = array_replace([
            'tableName' => 'sys_file_reference',
            'databaseRow' => ['uid' => 42],
            'parameterArray' => ['itemFormElName' => 'data[sys_file_reference][42][alternative]'],
        ], $overrides);

        $wizard = new AiAltTextWizard();
        $wizard->setData($data);

        return $wizard->render();
    }

    #[Test]
    public function rendersAButtonCarryingTheRecordReference(): void
    {
        $html = $this->render()['html'];

        $this->assertStringContainsString('t3js-a11y-ai-generate-alt', $html);
        $this->assertStringContainsString('data-record-uid="42"', $html);
        $this->assertStringContainsString('data-record-table="sys_file_reference"', $html);
        $this->assertStringContainsString('translated:aiAltText.button', $html);
    }

    /**
     * Without this the notifications in generate-alt-text.js stay English even
     * on a German backend -- the button label alone is not enough.
     */
    #[Test]
    public function registersTheBackendLabelFileForTheJavaScriptModule(): void
    {
        $result = $this->render();

        $this->assertContains(
            'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_ai.xlf',
            $result['additionalInlineLanguageLabelFiles']
        );
    }

    #[Test]
    public function offersAnAccessibleStatusAndAnErrorRegionAndAHint(): void
    {
        $html = $this->render()['html'];

        $this->assertStringContainsString('role="status" aria-live="polite"', $html);
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('translated:aiAltText.hint', $html);
        $this->assertMatchesRegularExpression('/aria-describedby="a11y-ai-alt-[0-9a-f]{32}-hint a11y-ai-alt-[0-9a-f]{32}-status"/', $html);
        $this->assertStringNotContainsString(' disabled', $html);
    }

    #[Test]
    public function registersTheJavaScriptModule(): void
    {
        $this->assertCount(1, $this->render()['javaScriptModules']);
    }

    /**
     * The alt text is a required field, so a new reference cannot be saved
     * without it -- the button has to work before the first save, from the
     * file the editor just picked rather than from a record UID.
     */
    #[Test]
    public function rendersAButtonCarryingTheSelectedFileForAnUnsavedReference(): void
    {
        $html = $this->render([
            'databaseRow' => [
                'uid' => 'NEW68f5e1b2c3d4e',
                'uid_local' => [['table' => 'sys_file', 'uid' => 7, 'title' => 'dummy.jpg']],
                'sys_language_uid' => 1,
            ],
            'effectivePid' => 12,
            'parameterArray' => ['itemFormElName' => 'data[sys_file_reference][NEW68f5e1b2c3d4e][alternative]'],
        ])['html'];

        $this->assertStringContainsString('t3js-a11y-ai-generate-alt', $html);
        $this->assertStringNotContainsString('data-record-uid', $html);
        $this->assertStringContainsString('data-file-uid="7"', $html);
        $this->assertStringContainsString('data-pid="12"', $html);
        $this->assertStringContainsString('data-language-uid="1"', $html);
        $this->assertStringContainsString('data-record-table="sys_file_reference"', $html);
    }

    /**
     * Depending on the major, FormEngine hands select-like fields over either
     * as the bare value or as a list of selected values.
     */
    #[Test]
    public function acceptsTheLanguageOfAnUnsavedReferenceAsAList(): void
    {
        $html = $this->render([
            'databaseRow' => [
                'uid' => 'NEW1',
                'uid_local' => [['table' => 'sys_file', 'uid' => 7]],
                'sys_language_uid' => ['2'],
            ],
            'effectivePid' => 12,
        ])['html'];

        $this->assertStringContainsString('data-language-uid="2"', $html);
    }

    /**
     * Without a selected file there is nothing to describe yet.
     */
    #[Test]
    public function rendersNothingForAnUnsavedReferenceWithoutAFile(): void
    {
        $result = $this->render(['databaseRow' => ['uid' => 'NEW1', 'uid_local' => []], 'effectivePid' => 12]);

        $this->assertSame('', $result['html']);
        $this->assertSame([], $result['javaScriptModules']);
        $this->assertSame([], $result['additionalInlineLanguageLabelFiles']);
    }

    /**
     * A new page still has a NEW... id and a root-level record has none, so
     * FormEngine resolves the page to 0 -- the endpoint refuses that, and a
     * button that can only ever fail is worse than none.
     */
    #[Test]
    public function rendersNothingForAnUnsavedReferenceWithoutAPage(): void
    {
        $result = $this->render([
            'databaseRow' => ['uid' => 'NEW1', 'uid_local' => [['table' => 'sys_file', 'uid' => 7]]],
            'effectivePid' => 0,
        ]);

        $this->assertSame('', $result['html']);
        $this->assertSame([], $result['javaScriptModules']);
    }

    /**
     * New metadata records only come from FAL itself, so there is no editor
     * workflow that needs the button before the first save there.
     */
    #[Test]
    public function rendersNothingForUnsavedMetadata(): void
    {
        $result = $this->render([
            'tableName' => 'sys_file_metadata',
            'databaseRow' => ['uid' => 'NEW1', 'file' => [['table' => 'sys_file', 'uid' => 7]]],
            'effectivePid' => 0,
        ]);

        $this->assertSame('', $result['html']);
    }

    #[Test]
    public function escapesTheTargetFieldName(): void
    {
        $html = $this->render([
            'parameterArray' => ['itemFormElName' => 'data["evil"]<script>'],
        ])['html'];

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }
}
