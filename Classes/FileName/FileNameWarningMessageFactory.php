<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FileName;

use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

/**
 * Builds the flash message in a class of its own: translating needs a booted container, the decision logic of the
 * checker does not.
 */
final class FileNameWarningMessageFactory implements FileNameWarningMessageFactoryInterface
{
    private const LABELS = 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang_filename.xlf:';

    public function createWarning(string $fileName, FileNameConventionMatch $match): FlashMessage
    {
        $title = LocalizationUtility::translate(self::LABELS . 'warning.title') ?? 'Image file name warning';
        $body = LocalizationUtility::translate(self::LABELS . 'warning.' . $match->pattern->value, null, [$fileName])
            ?? sprintf('The file name "%s" may not be suitable. Consider using a descriptive file name.', $fileName);

        return new FlashMessage($body, $title, ContextualFeedbackSeverity::WARNING, true);
    }
}
