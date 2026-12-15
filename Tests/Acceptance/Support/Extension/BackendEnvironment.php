<?php

declare(strict_types=1);

/*
 * This file is part of the TYPO3 extension "a11y_by_default".
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace FGTCLB\A11yByDefault\Tests\Acceptance\Support\Extension;

use Codeception\Event\SuiteEvent;
use TYPO3\CMS\Core\Session\Backend\SessionBackendInterface;
use TYPO3\CMS\Core\Session\SessionManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Acceptance\Extension\BackendEnvironment as TestingFrameworkBackendEnvironment;

/**
 * Builds the TYPO3 instance of the acceptance suite: the extension, the
 * fixtures of Fixtures/BackendEnvironment.csv, the site configuration, the
 * example image in fileadmin, and one backend session per user role. The roles
 * and their session identifiers are the ones of the Login module in
 * Backend.suite.yml.
 */
final class BackendEnvironment extends TestingFrameworkBackendEnvironment
{
    private const SESSIONS = [
        // be_users uid => session identifier
        1 => 'a11y-acceptance-session-admin',
        2 => 'a11y-acceptance-session-editor-with-module',
        3 => 'a11y-acceptance-session-editor-without-module',
    ];

    private const EXTENSION_PATH = 'typo3conf/ext/a11y_by_default';

    /**
     * @var array<string, mixed>
     */
    protected $localConfig = [
        'coreExtensionsToLoad' => [
            'core',
            'backend',
            'extbase',
            'fluid',
            'frontend',
            'fluid_styled_content',
            'install',
        ],
        'testExtensionsToLoad' => [
            'fgtclb/a11y-by-default',
        ],
        'csvDatabaseFixtures' => [
            __DIR__ . '/../../Fixtures/BackendEnvironment.csv',
        ],
        'copyInstanceFiles' => [
            self::EXTENSION_PATH . '/Tests/Acceptance/Fixtures/Sites/main/config.yaml' => [
                'typo3conf/sites/main/config.yaml',
            ],
            self::EXTENSION_PATH . '/Tests/Acceptance/Fixtures/Files/a11y-example.jpg' => [
                'fileadmin/a11y-example.jpg',
            ],
            self::EXTENSION_PATH . '/Tests/Acceptance/Fixtures/additional.php' => [
                'typo3conf/system/additional.php',
            ],
        ],
    ];

    public function bootstrapTypo3Environment(SuiteEvent $suiteEvent): void
    {
        parent::bootstrapTypo3Environment($suiteEvent);
        if (!$this->config['typo3Setup']) {
            return;
        }

        $sessionBackend = GeneralUtility::makeInstance(SessionManager::class)->getSessionBackend('BE');
        $this->createSessions($sessionBackend);
    }

    private function createSessions(SessionBackendInterface $sessionBackend): void
    {
        foreach (self::SESSIONS as $userId => $sessionIdentifier) {
            $sessionBackend->set($sessionIdentifier, [
                'ses_userid' => $userId,
                'ses_data' => serialize([]),
                // The value of a session without IP locking.
                'ses_iplock' => '[DISABLED]',
            ]);
        }
    }
}
