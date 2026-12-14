<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\Subject;

use TYPO3\CMS\Core\Resource\File;

final class FileSubject implements CheckSubjectInterface
{
    public function __construct(
        private readonly File $file,
    ) {}

    public function getFileUid(): int
    {
        return $this->file->getUid();
    }

    public function getFileReferenceUid(): ?int
    {
        return null;
    }

    public function getFile(): File
    {
        return $this->file;
    }
}
