<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck;

/**
 * Optional for a {@see CheckInterface}: implement it to ship the labels `finding.<identifier>` and
 * `issue.help.<identifier>` of the check in an own label resource. A key that does not resolve there is taken from
 * {@see ImageCheckLabels::FILE}.
 */
interface LabelReferenceProviderInterface
{
    /**
     * The prefix of every label reference of the check; the key is appended and the result is handed to
     * {@see \TYPO3\CMS\Core\Localization\LanguageService::sL()} unchanged. Either a file reference with trailing
     * colon, for example `LLL:EXT:my_extension/Resources/Private/Language/locallang.xlf:`, or, on TYPO3 14 only, a
     * translation domain with trailing colon, for example `my_extension.messages:`.
     */
    public function getLabelReferencePrefix(): string;
}
