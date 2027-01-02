<?php

declare(strict_types=1);

use PSN100\Cron\PsnpPlusCronJob;
use PSN100\PsnpPlus\PsnpPlusClient;
use PSN100\PsnpPlus\PsnpPlusGame;
use PSN100\PsnpPlus\PsnpPlusList;

require_once __DIR__ . '/CronJobTestCase.php';

final class PsnpPlusCronJobTest extends CronJobTestCase
{
    private const string LIST = '{"list":{"12":{"trophies":[1,5],"note":"Closed"}}}';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        new PsnpPlusList($this->database)->replace([new PsnpPlusGame(7, [1])]);
    }

    public function testTheListIsReplaced(): void
    {
        $this->runJob('data:application/json,' . self::LIST, $this->neverWait());

        $this->assertSame([[12, '[1, 5]', 'Closed']], $this->fetchList());
        $this->assertSame([], $this->fetchLog());
    }

    public function testTheOldListStaysUntilPsnpPlusAnswers(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'psn100-');
        $pause = $this->allowPauses(11);

        try {
            $this->runJob($file, function (int $seconds) use ($pause, $file): void {
                $pause($seconds);
                $this->assertSame([[7, '[1]', null]], $this->fetchList());

                if (count($this->pauses) === 11) {
                    file_put_contents($file, self::LIST);
                }
            });
        } finally {
            unlink($file);
        }

        $this->assertSame([[12, '[1, 5]', 'Closed']], $this->fetchList());
        // The pauses get longer, but never more than six hours.
        $this->assertSame([60, 120, 240, 480, 960, 1920, 3840, 7680, 15360, 21600, 21600], $this->pauses);
        $log = $this->fetchLog();
        $this->assertCount(11, $log);
        $this->assertStringContainsString(
            "PSNP+ job (downloading the list) failed, retrying in 60 s: PSNP+ didn't send JSON: Syntax error",
            $log[0]
        );
    }

    /**
     * @param Closure(int): void $sleeper
     */
    private function runJob(string $listUrl, Closure $sleeper): void
    {
        new PsnpPlusCronJob($this->jobDatabase, new PsnpPlusClient($listUrl), $sleeper)->run();
    }

    /**
     * @return list<list<int|string|null>>
     */
    private function fetchList(): array
    {
        return $this->fetchRows('SELECT psnprofiles_id, trophies, note FROM psnp_plus_game ORDER BY psnprofiles_id');
    }
}
