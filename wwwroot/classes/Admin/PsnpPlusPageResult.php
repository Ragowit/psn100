<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\PsnpPlus\PsnpPlusReport;

final readonly class PsnpPlusPageResult
{
    /**
     * @param ?PsnpPlusReport $report null before the list has been downloaded for the first time
     */
    public function __construct(public ?PsnpPlusReport $report, public ?AdminNotice $notice)
    {
    }
}
