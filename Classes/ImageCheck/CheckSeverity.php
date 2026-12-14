<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck;

enum CheckSeverity: string
{
    case OK = 'ok';
    case INFO = 'info';
    case WARNING = 'warning';
    case ERROR = 'error';

    public function weight(): int
    {
        return match ($this) {
            self::OK => 0,
            self::INFO => 1,
            self::WARNING => 2,
            self::ERROR => 3,
        };
    }
}
