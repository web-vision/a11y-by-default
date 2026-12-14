<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The edit forms render the severity badges too, so the stylesheet that colours "serious" must be loaded in the
 * whole backend and not only by the module and the page module summary.
 */
final class SeverityStylesheetRegistrationTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    #[Test]
    public function severityStylesheetIsRegisteredForTheWholeBackend(): void
    {
        $stylesheets = $GLOBALS['TYPO3_CONF_VARS']['BE']['stylesheets'] ?? [];

        $this->assertSame(
            'EXT:a11y_by_default/Resources/Public/Css/severity.css',
            $stylesheets['a11y_by_default'] ?? null,
        );
    }

    #[Test]
    public function registeredStylesheetExistsAndColoursTheSeriousBadge(): void
    {
        $path = GeneralUtility::getFileAbsFileName(
            $GLOBALS['TYPO3_CONF_VARS']['BE']['stylesheets']['a11y_by_default'] ?? '',
        );

        $this->assertNotSame('', $path);
        $this->assertFileExists($path);
        $this->assertStringContainsString('.a11y-severity-serious', (string)file_get_contents($path));
    }
}
