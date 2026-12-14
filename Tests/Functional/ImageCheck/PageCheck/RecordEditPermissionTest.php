<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\ImageCheck\PageCheck\CollectedReference;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\RecordEditPermission;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RecordEditPermissionTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'a11y_by_default',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/ImageCheck/Database/EditPermissionScenario.csv');
    }

    private function mayEdit(int $backendUserUid, int $languageUid = 0, string $table = 'tt_content', int $pageId = 1): bool
    {
        $backendUser = $this->setUpBackendUser($backendUserUid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $reference = new CollectedReference($this->createMock(FileReference::class), 10, 'Teaser', 'Image', $languageUid, false, $table, 10);

        return $this->get(RecordEditPermission::class)->forPage($pageId, $backendUser)($reference);
    }

    #[Test]
    public function allowsEditorsWithTableAndLanguageAccess(): void
    {
        $this->assertTrue($this->mayEdit(2));
    }

    #[Test]
    public function refusesWithoutTablesModify(): void
    {
        $this->assertFalse($this->mayEdit(3));
    }

    #[Test]
    public function refusesLanguagesTheEditorMayNotEdit(): void
    {
        $this->assertFalse($this->mayEdit(4, 0));
        $this->assertTrue($this->mayEdit(4, 1));
    }

    #[Test]
    public function refusesItemTablesNotInTablesModify(): void
    {
        $this->assertFalse($this->mayEdit(2, table: 'sys_category'));
    }

    #[Test]
    public function refusesPagesWhoseContentTheEditorMayNotEdit(): void
    {
        $this->assertTrue($this->mayEdit(2, pageId: 1));
        $this->assertFalse($this->mayEdit(2, pageId: 2));
    }

    #[Test]
    public function refusesPagesThatDoNotExist(): void
    {
        $this->assertFalse($this->mayEdit(1, pageId: 999));
    }
}
