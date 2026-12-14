<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Core13\FileName;

use FGTCLB\A11yByDefault\FileName\FileNameTransliteratorInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Core\Charset\CharsetConverter;
use TYPO3\CMS\Core\Utility\GeneralUtility;

#[AsAlias(FileNameTransliteratorInterface::class)]
final class FileNameTransliterator implements FileNameTransliteratorInterface
{
    public function transliterate(string $value): string
    {
        return GeneralUtility::makeInstance(CharsetConverter::class)->specCharsToASCII('utf-8', $value);
    }
}
