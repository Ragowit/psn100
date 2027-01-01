<?php

declare(strict_types=1);

namespace PSN100;

/**
 * What nobody can do too often. Each address and each of these is counted for itself.
 */
enum IpRateLimitBucket: string
{
    case QueuePoll = 'queue_poll';
    case QueueSubmit = 'queue_submit';
    case PlayerReport = 'player_report';
    case ScanLogPoll = 'scan_log_poll';
    case IgdbSubmission = 'igdb_submission';
    case IgdbFilterSearch = 'igdb_filter_search';
    case AdminLogin = 'admin_login';

    /**
     * @return array{int, int} the number of times, and in how many seconds
     */
    public function limits(): array
    {
        return match ($this) {
            self::QueuePoll => [120, 120],
            self::QueueSubmit => [10, 60],
            self::PlayerReport => [5, 60],
            self::ScanLogPoll => [30, 60],
            self::IgdbSubmission => [5, 60],
            self::IgdbFilterSearch => [60, 60],
            self::AdminLogin => [5, 900],
        };
    }
}
