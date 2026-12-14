<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\ImageCheck\PageCheck;

final readonly class PageReportOutcome
{
    /**
     * The report is only null for Forbidden.
     */
    private function __construct(
        public PageReportAccess $access,
        public ?PageCheckReport $report = null,
    ) {}

    public static function forbidden(): self
    {
        return new self(PageReportAccess::Forbidden);
    }

    public static function ready(PageCheckReport $report): self
    {
        return new self(PageReportAccess::Ready, $report);
    }
}
