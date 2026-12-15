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

use TYPO3\CMS\Core\Cache\Backend\FileBackend;

// A page module scan renders the preview while further requests of the backend run. On SQLite, a write of one of
// them locks the whole database, and the preview fails with "database is locked" when it writes its rootline. The
// caches the core keeps in the database therefore go to files in the acceptance instance.
foreach (['hash', 'pages', 'rootline'] as $cacheIdentifier) {
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations'][$cacheIdentifier]['backend'] = FileBackend::class;
    unset($GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations'][$cacheIdentifier]['options']['compression']);
}
