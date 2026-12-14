<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Backend;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;

/**
 * Whether a backend user sees the accessibility results anywhere in the backend: exactly when the user may open
 * the accessibility module. That is the module permission of the user or a group, in the live workspace, and in the
 * other workspaces when the extension configuration opens the module to them.
 */
#[Autoconfigure(public: true)]
final class A11yModuleAccess
{
    private const MODULE_IDENTIFIER = 'web_a11y_by_default';

    public function __construct(
        private readonly ModuleProvider $moduleProvider,
    ) {}

    public function isGranted(BackendUserAuthentication $backendUser): bool
    {
        return $this->moduleProvider->accessGranted(self::MODULE_IDENTIFIER, $backendUser);
    }
}
