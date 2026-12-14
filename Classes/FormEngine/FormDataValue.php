<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FormEngine;

final class FormDataValue
{
    /**
     * FormEngine prepares relation and select fields as a list, group fields as items carrying a `uid` and
     * select-like fields as bare values, while a plain field can still arrive as a scalar.
     */
    public static function firstSelectedUid(mixed $value): int
    {
        if (is_array($value)) {
            $value = reset($value);
        }
        if (is_array($value)) {
            $value = $value['uid'] ?? 0;
        }

        return is_numeric($value) ? (int)$value : 0;
    }
}
