<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast;

/**
 * The label file of everything the text contrast check tells an editor. Append the key of a label to {@see self::FILE}.
 */
final class TextContrastLabels
{
    public const PATH = 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_textcontrast.xlf';
    public const FILE = self::PATH . ':';
}
