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

namespace FGTCLB\A11yByDefault\Tests\Acceptance\Backend;

use FGTCLB\A11yByDefault\Tests\Acceptance\Support\BackendTester;

/**
 * Proves the suite itself: every fixture user gets a working backend session.
 */
final class LoginCest
{
    public function adminLogsIn(BackendTester $I): void
    {
        $I->useExistingSession('admin');
        $I->seeElement('iframe[name="list_frame"]');
    }

    public function editorWithModuleAccessLogsIn(BackendTester $I): void
    {
        $I->useExistingSession('editorWithModule');
        $I->seeElement('iframe[name="list_frame"]');
    }

    public function editorWithoutModuleAccessLogsIn(BackendTester $I): void
    {
        $I->useExistingSession('editorWithoutModule');
        $I->seeElement('iframe[name="list_frame"]');
    }
}
