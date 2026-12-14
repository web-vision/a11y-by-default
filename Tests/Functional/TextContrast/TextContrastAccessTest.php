<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\TextContrast;

use FGTCLB\A11yByDefault\TextContrast\TextContrastAccess;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Runs as a backend request, so the core itself sets up the storage
 * permissions and file mounts of the user (StoragePermissionsAspect) the way
 * every entry point will see them.
 */
final class TextContrastAccessTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'a11y_by_default',
    ];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Unit/Fixtures/TextContrast/g05_scrim.png' => 'fileadmin/g05_scrim.png',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/TextContrastScenario.csv');
    }

    /**
     * The editor without readFile has the file inside a mount, so only the
     * file permission itself refuses. The read-only mount mirrors the core,
     * which refuses editMeta there although the user may edit the table.
     *
     * @return array<string, array{int, bool, bool}>
     */
    public static function users(): array
    {
        return [
            'admin' => [1, true, true],
            'editor with file mount and metadata rights' => [2, true, true],
            'editor without metadata rights' => [3, true, false],
            'editor without file mount' => [4, false, false],
            'editor without file read permission' => [5, false, false],
            'editor on a read-only file mount' => [6, true, false],
        ];
    }

    #[Test]
    #[DataProvider('users')]
    public function grantsViewingAndAnalysingPerUser(int $userUid, bool $mayView, bool $mayAnalyze): void
    {
        $backendUser = $this->setUpBackendUser($userUid);
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://localhost/typo3/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $file = $this->get(ResourceFactory::class)->getFileObject(1);
        $access = $this->get(TextContrastAccess::class);

        $this->assertSame($mayView, $access->mayView($backendUser, $file));
        $this->assertSame($mayAnalyze, $access->mayAnalyze($backendUser, $file));
    }

    /**
     * Without a backend request the core leaves the storage unrestricted;
     * trusting that would let any editor in.
     */
    #[Test]
    public function refusesEditorsOnAStorageThatDoesNotEvaluatePermissions(): void
    {
        $backendUser = $this->setUpBackendUser(2);
        $file = $this->get(ResourceFactory::class)->getFileObject(1);

        $this->assertFalse($this->get(TextContrastAccess::class)->mayView($backendUser, $file));
    }
}
