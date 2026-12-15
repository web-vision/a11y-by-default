<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Functional\Backend;

use FGTCLB\A11yByDefault\Backend\PageContent\PageContentKind;
use FGTCLB\A11yByDefault\Backend\PageContent\PageContentSourceResolver;
use FGTCLB\A11yByDefault\Backend\PageContent\PageLinkType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\VisibilityAspect;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageContentSourceResolverTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['a11y_by_default'];

    protected function setUp(): void
    {
        parent::setUp();
        GeneralUtility::mkdir_deep(Environment::getPublicPath() . '/fileadmin');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Backend/PageContentSource.csv');
        // The field of the link differs: "url" up to TYPO3 13, "link" from TYPO3 14 on.
        $this->importCSVDataSet(sprintf(
            __DIR__ . '/../Fixtures/Backend/PageContentSourceLinks%d.csv',
            (new Typo3Version())->getMajorVersion(),
        ));
        $this->setUpBackendUser(1);
        // What the backend application sets for every backend request: hidden and scheduled pages are found.
        $this->get(Context::class)->setAspect('visibility', new VisibilityAspect(true, true, false, true));
    }

    #[Test]
    #[DataProvider('pagesWithContentOfTheirOwn')]
    public function aPageWithContentOfItsOwnIsScanned(int $pageId): void
    {
        $subject = $this->get(PageContentSourceResolver::class);

        $source = $subject->resolve($pageId);

        $this->assertSame(PageContentKind::OwnContent, $source->kind);
        $this->assertTrue($source->isScannable());
    }

    public static function pagesWithContentOfTheirOwn(): \Generator
    {
        yield 'standard page' => ['pageId' => 1];
        yield 'mount point showing its own content' => ['pageId' => 20];
        yield 'page that does not exist' => ['pageId' => 999];
    }

    #[Test]
    #[DataProvider('pagesWithoutFrontend')]
    public function aPageWithoutFrontendIsNotScanned(int $pageId): void
    {
        $subject = $this->get(PageContentSourceResolver::class);

        $source = $subject->resolve($pageId);

        $this->assertSame(PageContentKind::NoFrontend, $source->kind);
        $this->assertFalse($source->isScannable());
    }

    public static function pagesWithoutFrontend(): \Generator
    {
        yield 'folder' => ['pageId' => 10];
        yield 'spacer' => ['pageId' => 11];
        yield 'recycler, no page type since TYPO3 13' => ['pageId' => 12];
    }

    #[Test]
    #[DataProvider('pagesShowingAnotherPage')]
    public function aPageShowingAnotherPageNamesThatPage(int $pageId, PageContentKind $kind, ?int $targetPageId): void
    {
        $subject = $this->get(PageContentSourceResolver::class);

        $source = $subject->resolve($pageId);

        $this->assertSame($kind, $source->kind);
        $this->assertSame($targetPageId, $source->targetPageId);
        $this->assertFalse($source->isScannable());
    }

    public static function pagesShowingAnotherPage(): \Generator
    {
        yield 'shortcut to a page' => ['pageId' => 13, 'kind' => PageContentKind::Shortcut, 'targetPageId' => 1];
        yield 'shortcut to the first visible subpage' => ['pageId' => 14, 'kind' => PageContentKind::Shortcut, 'targetPageId' => 41];
        yield 'shortcut to the first subpage without subpages' => ['pageId' => 15, 'kind' => PageContentKind::Shortcut, 'targetPageId' => null];
        yield 'shortcut to the parent page' => ['pageId' => 17, 'kind' => PageContentKind::Shortcut, 'targetPageId' => 1];
        yield 'shortcut to a page that does not exist' => ['pageId' => 18, 'kind' => PageContentKind::Shortcut, 'targetPageId' => null];
        yield 'shortcut without target' => ['pageId' => 22, 'kind' => PageContentKind::Shortcut, 'targetPageId' => null];
        yield 'shortcut to the first subpage of a selected page' => ['pageId' => 23, 'kind' => PageContentKind::Shortcut, 'targetPageId' => 52];
        yield 'shortcut to the parent page of a selected page' => ['pageId' => 24, 'kind' => PageContentKind::Shortcut, 'targetPageId' => 50];
        yield 'shortcut to the first subpage, skipping a folder' => ['pageId' => 28, 'kind' => PageContentKind::Shortcut, 'targetPageId' => 54];
        yield 'shortcut to a shortcut, followed to its target' => ['pageId' => 25, 'kind' => PageContentKind::Shortcut, 'targetPageId' => 1];
        yield 'shortcut in a loop' => ['pageId' => 26, 'kind' => PageContentKind::Shortcut, 'targetPageId' => null];
        yield 'mount point showing the mounted page' => ['pageId' => 19, 'kind' => PageContentKind::MountPoint, 'targetPageId' => 1];
        yield 'mount point of a page that does not exist' => ['pageId' => 21, 'kind' => PageContentKind::MountPoint, 'targetPageId' => null];
    }

    #[Test]
    #[Group('not-core-14')]
    public function aShortcutToARandomSubpageHasNoTarget(): void
    {
        $subject = $this->get(PageContentSourceResolver::class);

        $source = $subject->resolve(16);

        $this->assertSame(PageContentKind::ShortcutToRandomSubpage, $source->kind);
        $this->assertNull($source->targetPageId);
    }

    /**
     * TYPO3 14 removed the random subpage; such a shortcut leads to the first subpage.
     */
    #[Test]
    #[Group('not-core-13')]
    public function aShortcutToARandomSubpageLeadsToTheFirstSubpage(): void
    {
        $subject = $this->get(PageContentSourceResolver::class);

        $source = $subject->resolve(16);

        $this->assertSame(PageContentKind::Shortcut, $source->kind);
        $this->assertSame(42, $source->targetPageId);
    }

    #[Test]
    #[DataProvider('linkPages')]
    public function aLinkNamesWhatItLinksTo(int $pageId, PageLinkType $type, string $value, ?int $targetPageId): void
    {
        $subject = $this->get(PageContentSourceResolver::class);

        $source = $subject->resolve($pageId);

        $this->assertSame(PageContentKind::Link, $source->kind);
        $this->assertFalse($source->isScannable());
        $this->assertSame($type, $source->link?->type);
        $this->assertSame($value, $source->link->value);
        $this->assertSame($targetPageId, $source->targetPageId);
    }

    public static function linkPages(): \Generator
    {
        yield 'page' => ['pageId' => 30, 'type' => PageLinkType::Page, 'value' => 't3://page?uid=1', 'targetPageId' => 1];
        yield 'page that does not exist' => ['pageId' => 37, 'type' => PageLinkType::Page, 'value' => 't3://page?uid=999', 'targetPageId' => null];
        yield 'file' => ['pageId' => 31, 'type' => PageLinkType::File, 'value' => 'price-list.pdf', 'targetPageId' => null];
        yield 'e-mail address' => ['pageId' => 32, 'type' => PageLinkType::Email, 'value' => 'info@example.com', 'targetPageId' => null];
        yield 'external address' => ['pageId' => 33, 'type' => PageLinkType::Url, 'value' => 'https://example.com/prices?from=1&to=2', 'targetPageId' => null];
        yield 'telephone number' => ['pageId' => 34, 'type' => PageLinkType::Telephone, 'value' => '+49301234567', 'targetPageId' => null];
        yield 'nothing' => ['pageId' => 35, 'type' => PageLinkType::None, 'value' => '', 'targetPageId' => null];
        yield 'unknown kind' => ['pageId' => 36, 'type' => PageLinkType::Other, 'value' => 'unknown:value', 'targetPageId' => null];
    }
}
