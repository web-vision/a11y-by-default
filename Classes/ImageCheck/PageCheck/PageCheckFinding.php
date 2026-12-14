<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck;

use FGTCLB\A11yByDefault\ImageCheck\CheckResult;

final readonly class PageCheckFinding
{
    public function __construct(
        public CollectedReference $reference,
        public CheckResult $result,
    ) {}
}
