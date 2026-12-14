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

namespace FGTCLB\A11yByDefault\Tests\Acceptance\Support;

use Codeception\Actor;
use FGTCLB\A11yByDefault\Tests\Acceptance\Support\_generated\BackendTesterActions;

/**
 * Actor of the backend suite. The actions come from the modules enabled in
 * Backend.suite.yml; "codecept build" generates BackendTesterActions, the
 * runner suite does it before every run.
 */
final class BackendTester extends Actor
{
    use BackendTesterActions;
}
