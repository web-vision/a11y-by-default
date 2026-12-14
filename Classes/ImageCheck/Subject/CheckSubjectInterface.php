<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\Subject;

use TYPO3\CMS\Core\Resource\File;

interface CheckSubjectInterface
{
    public function getFileUid(): int;

    public function getFileReferenceUid(): ?int;

    public function getFile(): File;
}
