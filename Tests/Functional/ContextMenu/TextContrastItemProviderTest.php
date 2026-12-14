<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\ContextMenu;

use FGTCLB\A11yByDefault\ContextMenu\TextContrastItemProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class TextContrastItemProviderTest extends FunctionalTestCase
{
    private const ITEM = 'a11yByDefaultTextContrast';

    protected array $testExtensionsToLoad = [
        'a11y_by_default',
    ];

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/a11y_by_default/Tests/Unit/Fixtures/TextContrast/g05_scrim.png' => 'fileadmin/g05_scrim.png',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'a11y_by_default' => [
                'features' => ['textContrast' => '1'],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/TextContrastScenario.csv');
    }

    #[Test]
    public function addsItemForImage(): void
    {
        $items = $this->itemsFor(2, '1:/g05_scrim.png');

        $this->assertArrayHasKey(self::ITEM, $items);
        $this->assertSame('checkTextContrast', $items[self::ITEM]['callbackAction']);
        $this->assertSame('1', (string)$items[self::ITEM]['additionalAttributes']['data-file-uid']);
        $this->assertSame('g05_scrim.png', $items[self::ITEM]['additionalAttributes']['data-dialog-title']);
        $this->assertSame(
            '@fgtclb/a11y-by-default/text-contrast-context-menu',
            $items[self::ITEM]['additionalAttributes']['data-callback-module'],
        );
    }

    /**
     * The dialog opens in the top frame, which has no label file in TYPO3.lang.
     */
    #[Test]
    public function carriesTheLabelsOfTheDialogAsDataAttributes(): void
    {
        $attributes = $this->itemsFor(2, '1:/g05_scrim.png')[self::ITEM]['additionalAttributes'];

        $this->assertSame('Close', $attributes['data-label-close']);
        $this->assertSame('Checking…', $attributes['data-label-busy']);
        $this->assertSame('Checking the contrast of the text in the image.', $attributes['data-label-working']);
        $this->assertSame('The contrast check is finished.', $attributes['data-label-done']);
        $this->assertSame('The request failed.', $attributes['data-label-error']);
    }

    #[Test]
    public function noItemForNonImage(): void
    {
        $this->assertArrayNotHasKey(self::ITEM, $this->itemsFor(2, '1:/document.txt'));
    }

    #[Test]
    public function noItemWhenDisabled(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['a11y_by_default']['features']['textContrast'] = 0;

        $this->assertArrayNotHasKey(self::ITEM, $this->itemsFor(2, '1:/g05_scrim.png'));
    }

    #[Test]
    public function noItemForFolder(): void
    {
        $this->assertArrayNotHasKey(self::ITEM, $this->itemsFor(2, '1:/'));
    }

    #[Test]
    public function noItemForUnknownFile(): void
    {
        $this->assertArrayNotHasKey(self::ITEM, $this->itemsFor(2, '1:/missing.png'));
    }

    #[Test]
    public function canHandleOnlySysFile(): void
    {
        $this->setUpBackendRequest(2);
        $provider = $this->get(TextContrastItemProvider::class);

        $provider->setContext('pages', '1');
        $this->assertFalse($provider->canHandle());

        $provider->setContext('sys_file', '1:/g05_scrim.png');
        $this->assertTrue($provider->canHandle());
    }

    #[Test]
    public function noItemForUserWithoutMetadataEditRight(): void
    {
        $this->assertArrayNotHasKey(self::ITEM, $this->itemsFor(3, '1:/g05_scrim.png'));
    }

    #[Test]
    public function itemForEditorWithAnalyzeRight(): void
    {
        $this->assertArrayHasKey(self::ITEM, $this->itemsFor(2, '1:/g05_scrim.png'));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function itemsFor(int $userUid, string $identifier): array
    {
        $this->setUpBackendRequest($userUid);
        $provider = $this->get(TextContrastItemProvider::class);
        $provider->setContext('sys_file', $identifier);

        return $provider->addItems([]);
    }

    private function setUpBackendRequest(int $userUid): void
    {
        $backendUser = $this->setUpBackendUser($userUid);
        // The provider reads both globals in its constructor, so they have to
        // exist before it is fetched from the container.
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $request = (new ServerRequest('https://localhost/typo3/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        // v14 resolves icon URLs through the request's normalized params.
        $GLOBALS['TYPO3_REQUEST'] = $request->withAttribute(
            'normalizedParams',
            NormalizedParams::createFromRequest($request),
        );
    }
}
