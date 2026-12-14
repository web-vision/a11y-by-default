<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\Subject;

use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;

final class FileReferenceSubject implements CheckSubjectInterface
{
    /**
     * @param string|null $languageIsoCode ISO 639-1 code of the record the reference belongs to; null when
     *        unknown, checks then fall back to their defaults
     */
    public function __construct(
        private readonly FileReference $fileReference,
        private readonly ?string $languageIsoCode = null,
    ) {}

    public function getFileUid(): int
    {
        return $this->fileReference->getOriginalFile()->getUid();
    }

    public function getFileReferenceUid(): int
    {
        return $this->fileReference->getUid();
    }

    public function getFile(): File
    {
        return $this->fileReference->getOriginalFile();
    }

    public function getFileReference(): FileReference
    {
        return $this->fileReference;
    }

    public function getLanguageIsoCode(): ?string
    {
        return $this->languageIsoCode;
    }

    /**
     * The value the frontend renders: `FileReference::getProperty()` merges the file metadata in and only lets
     * non-NULL reference values win, so a reference with `alternative = NULL` yields the metadata alt text.
     * `getProperty()` throws for unknown keys, hence the `hasProperty()` guard.
     *
     * @param non-empty-string $property
     */
    public function getEffectiveText(string $property): string
    {
        if (!$this->fileReference->hasProperty($property)) {
            return '';
        }

        $value = $this->fileReference->getProperty($property);

        return is_scalar($value) ? trim((string)$value) : '';
    }

    /**
     * Whether an editor marked the image as decorative (`tx_a11ybydefault_decorative`). A decorative image takes
     * no part in any check.
     */
    public function isDecorative(): bool
    {
        return $this->fileReference->hasProperty('tx_a11ybydefault_decorative')
            && (bool)$this->fileReference->getProperty('tx_a11ybydefault_decorative');
    }
}
