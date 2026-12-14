<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast;

use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\Rule\TextContrastCheck;

/**
 * Text in a decorative image is not content, so its contrast is irrelevant.
 * The check itself is per file and cannot know how a reference uses it.
 */
final class DecorativeFilter
{
    /**
     * @param list<CheckResult> $results
     * @return list<CheckResult>
     */
    public function filter(array $results, bool $isDecorative): array
    {
        if (!$isDecorative) {
            return $results;
        }

        return array_values(array_filter(
            $results,
            static fn(CheckResult $result): bool => $result->checkIdentifier !== TextContrastCheck::IDENTIFIER,
        ));
    }
}
