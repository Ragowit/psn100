<?php

declare(strict_types=1);

use PSN100\IpRateLimitBucket;
use PSN100\IpRateLimitService;

require_once __DIR__ . '/MysqlTestCase.php';

final class IpRateLimitServiceTest extends MysqlTestCase
{
    private const string IP_ADDRESS = '192.0.2.1';

    private IpRateLimitService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new IpRateLimitService($this->database);
    }

    public function testEverythingHasItsOwnLimit(): void
    {
        foreach (IpRateLimitBucket::cases() as $bucket) {
            $this->assertSame($bucket->limits()[0], $this->countAllowed($bucket, 125), $bucket->name);
        }
    }

    public function testEveryAddressIsCountedForItself(): void
    {
        // An unknown address is empty.
        foreach ([self::IP_ADDRESS, '192.0.2.2', '2001:db8::1', ''] as $ipAddress) {
            $this->assertSame(5, $this->countAllowed(IpRateLimitBucket::AdminLogin, 7, $ipAddress));
        }
    }

    public function testTheCountStartsOverWhenTheTimeHasPassed(): void
    {
        $this->assertSame(5, $this->countAllowed(IpRateLimitBucket::PlayerReport, 7));

        $this->letTimePass(50);
        $this->assertSame(0, $this->countAllowed(IpRateLimitBucket::PlayerReport, 1));

        // The minute is counted from the first request, and not from the last one.
        $this->letTimePass(10);
        $this->assertSame(5, $this->countAllowed(IpRateLimitBucket::PlayerReport, 7));

        $this->letTimePass(50);
        $this->assertSame(0, $this->countAllowed(IpRateLimitBucket::PlayerReport, 1));
    }

    public function testAnAddressCanBeForgiven(): void
    {
        $this->assertSame(5, $this->countAllowed(IpRateLimitBucket::AdminLogin, 7));
        $this->assertSame(5, $this->countAllowed(IpRateLimitBucket::PlayerReport, 7));
        $this->assertSame(5, $this->countAllowed(IpRateLimitBucket::AdminLogin, 7, '192.0.2.2'));

        $this->service->forget(self::IP_ADDRESS, IpRateLimitBucket::AdminLogin);

        $this->assertSame(0, $this->countAllowed(IpRateLimitBucket::PlayerReport, 1));
        $this->assertSame(0, $this->countAllowed(IpRateLimitBucket::AdminLogin, 1, '192.0.2.2'));
        $this->assertSame(5, $this->countAllowed(IpRateLimitBucket::AdminLogin, 7));
    }

    public function testOnlyOldCountsAreDeleted(): void
    {
        // More than what is deleted at a time.
        $rows = implode(', ', array_map(static fn (int $number): string => "('{$number}', NOW(), 1)", range(1, 2001)));
        $this->database->exec("INSERT INTO ip_rate_limit (bucket_key, window_start, request_count) VALUES {$rows}");
        $this->letTimePass(3000);
        $this->assertSame(5, $this->countAllowed(IpRateLimitBucket::AdminLogin, 7));

        $this->service->deleteOld();
        $this->assertSame(2002, $this->countRows());

        $this->letTimePass(601);
        $this->service->deleteOld();

        // The longest limit is shorter than an hour, so the address is still stopped.
        $this->assertSame(1, $this->countRows());
        $this->assertSame(0, $this->countAllowed(IpRateLimitBucket::AdminLogin, 1));
    }

    private function countAllowed(IpRateLimitBucket $bucket, int $attempts, string $ipAddress = self::IP_ADDRESS): int
    {
        $allowed = 0;

        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            $allowed += $this->service->checkAndRecord($ipAddress, $bucket) ? 1 : 0;
        }

        return $allowed;
    }

    private function letTimePass(int $seconds): void
    {
        $this->database->exec("UPDATE ip_rate_limit SET window_start = window_start - INTERVAL {$seconds} SECOND");
    }

    private function countRows(): int
    {
        return (int) $this->database->query('SELECT COUNT(*) FROM ip_rate_limit')->fetchColumn();
    }
}
