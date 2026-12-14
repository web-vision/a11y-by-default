<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FileName;

/**
 * Maps non-ASCII characters the way FAL does when `UTF8filesystem` is off (`Übersicht` becomes `Uebersicht`). Core
 * moved this from `CharsetConverter::specCharsToASCII()` to `CharsetConverter::utf8_char_mapping()` in v14, hence one
 * implementation per core major version.
 */
interface FileNameTransliteratorInterface
{
    public function transliterate(string $value): string;
}
