<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Backend;

use FGTCLB\A11yByDefault\Backend\A11yModuleAccess;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class A11yModuleAccessTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/module_access_be_users.csv');
    }

    #[Test]
    public function adminIsGranted(): void
    {
        $this->setUpBackendUser(1);
        $subject = $this->get(A11yModuleAccess::class);

        $this->assertTrue($subject->isGranted($GLOBALS['BE_USER']));
    }

    #[Test]
    public function editorWithModuleAccessThroughTheGroupIsGranted(): void
    {
        $this->setUpBackendUser(2);
        $subject = $this->get(A11yModuleAccess::class);

        $this->assertTrue($subject->isGranted($GLOBALS['BE_USER']));
    }

    #[Test]
    public function editorWithoutModuleAccessIsDenied(): void
    {
        $this->setUpBackendUser(3);
        $subject = $this->get(A11yModuleAccess::class);

        $this->assertFalse($subject->isGranted($GLOBALS['BE_USER']));
    }
}
