<?php

declare(strict_types=1);

require_once __DIR__ . '/TestCase.php';

final class SessionManagerTest extends TestCase
{
    public function testReleaseSavesTheSessionAndDropsItsLock(): void
    {
        // Runs in its own process because the test runner has already sent output.
        $script = sprintf(
            <<<'PHP'
            require %s;
            session_save_path(sys_get_temp_dir());
            PSN100\SessionManager::ensureStarted();
            $_SESSION['kept'] = 'yes';
            PSN100\SessionManager::release();
            PSN100\SessionManager::release();
            $result = [PSN100\SessionManager::isActive(), $_SESSION['kept']];
            session_start();
            session_destroy();
            echo json_encode($result);
            PHP,
            var_export(__DIR__ . '/../wwwroot/autoload.php', true)
        );

        exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script) . ' 2>&1', $output, $exitCode);

        $this->assertSame('[false,"yes"]', implode("\n", $output));
        $this->assertSame(0, $exitCode);
    }

    public function testLongAdminActionsReleaseTheSessionAfterAuthentication(): void
    {
        $pages = ['rescan_process.php' => '->handleRequest(', 'merge_process.php' => '->processRequest('];

        foreach ($pages as $page => $call) {
            $source = (string) file_get_contents(__DIR__ . '/../wwwroot/admin/' . $page);
            $authentication = strpos($source, "__DIR__ . '/bootstrap.php'");
            $release = strpos($source, 'SessionManager::release();');
            $work = strpos($source, $call);

            $this->assertTrue($authentication !== false && $release !== false && $work !== false);
            $this->assertTrue($authentication < $release && $release < $work);
        }
    }
}
