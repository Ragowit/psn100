<?php

declare(strict_types=1);

use PSN100\Admin\AdminNotice;

require_once __DIR__ . '/TestCase.php';

final class AdminNoticeTest extends TestCase
{
    public function testShowsWhatHasBeenDone(): void
    {
        $this->assertSame(
            '<div class="alert alert-success" role="alert">Saved &lt;b&gt;.</div>',
            AdminNotice::success('Saved <b>.')->render()
        );
        $this->assertSame(
            '<div class="alert alert-success" role="alert">Saved.<ul class="mb-0"><li>One</li><li>&lt;b&gt;</li></ul></div>',
            AdminNotice::success('Saved.', ['One', '<b>'])->render()
        );
    }

    public function testShowsWhatIsWrittenForTheAdmin(): void
    {
        $notice = AdminNotice::of(static fn () => throw new RuntimeException('Fill in <name>.'));

        $this->assertTrue($notice->isError);
        $this->assertSame('<div class="alert alert-danger" role="alert">Fill in &lt;name&gt;.</div>', $notice->render());
    }

    public function testWritesOtherErrorsToTheErrorLog(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'notice');
        $errorLog = (string) ini_set('error_log', $file);

        try {
            foreach ([new PDOException('SELECT failed'), new TypeError('Wrong type')] as $exception) {
                $notice = AdminNotice::of(static fn () => throw $exception);

                $this->assertTrue($notice->isError);
                $this->assertSame('Something went wrong. The details are in the PHP error log.', $notice->text);
                $this->assertStringContainsString($exception->getMessage(), (string) file_get_contents($file));
            }
        } finally {
            ini_set('error_log', $errorLog);
            unlink($file);
        }
    }

    public function testReturnsTheNoticeOfTheTask(): void
    {
        $notice = AdminNotice::success('Saved.');

        $this->assertTrue($notice === AdminNotice::of(static fn () => $notice));
    }
}
