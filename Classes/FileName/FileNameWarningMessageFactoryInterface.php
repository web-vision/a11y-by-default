<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FileName;

use TYPO3\CMS\Core\Messaging\FlashMessage;

interface FileNameWarningMessageFactoryInterface
{
    public function createWarning(string $fileName, FileNameConventionMatch $match): FlashMessage;
}
