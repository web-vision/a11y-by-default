<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\AltText;

use FGTCLB\A11yByDefault\AltText\MissingAltTextFinder;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class MissingAltTextFinderTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    /**
     * The fixture holds a live row, a workspace version of it and a row of a file that is marked as missing. Only
     * the live row of the existing file is worth a paid vision call, and only a live record may be written by the
     * command.
     */
    #[Test]
    public function findsOnlyLiveMetadataOfExistingFiles(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/MissingAltTextFinderScenario.csv');
        $finder = $this->get(MissingAltTextFinder::class);

        $uids = array_map(static fn(array $row): int => (int)$row['uid'], iterator_to_array($finder->rows(), false));

        $this->assertSame([1], $uids);
        $this->assertSame(1, $finder->count());
    }
}
