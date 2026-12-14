<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FormEngine\Container;

use FGTCLB\A11yByDefault\Backend\A11yModuleAccess;
use FGTCLB\A11yByDefault\FormEngine\FindingsContainerClassesInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Form\NodeResolverInterface;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;

/**
 * Swaps the tab containers of a content element's own edit form for ones that show its image findings above the
 * tabs. Inline children (file references, nested elements), new records and users without access to the
 * accessibility module keep the core containers: for them the form looks as without this extension.
 *
 * Known limitation: the containers are subclasses of the core ones, so for users with access to the module they
 * replace a container that another extension registered for the same render type (nodeRegistry or XCLASS).
 * @todo Wrap the container that FormEngine would have resolved instead of extending the core class.
 *
 * FormEngine creates the resolver per node and sets its data, so the service must not be shared.
 */
#[Autoconfigure(public: true, shared: false)]
final class ContentElementFindingsResolver implements NodeResolverInterface
{
    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(
        private readonly A11yModuleAccess $moduleAccess,
        private readonly FindingsContainerClassesInterface $containerClasses,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public function setData(array $data): void
    {
        $this->data = $data;
    }

    public function resolve(): ?string
    {
        if (($this->data['tableName'] ?? '') !== 'tt_content'
            || ($this->data['isInlineChild'] ?? false)
            || ($this->data['command'] ?? '') !== 'edit'
        ) {
            return null;
        }

        $containerClass = match ($this->data['renderType'] ?? '') {
            'tabsContainer' => $this->containerClasses->tabsContainer(),
            'noTabsContainer' => $this->containerClasses->noTabsContainer(),
            default => null,
        };
        if ($containerClass === null) {
            return null;
        }

        $backendUser = $GLOBALS['BE_USER'] ?? null;

        return $backendUser instanceof BackendUserAuthentication && $this->moduleAccess->isGranted($backendUser)
            ? $containerClass
            : null;
    }
}
