<?php

declare(strict_types=1);

use PSN100\Admin\AdminRequest;
use PSN100\Admin\WorkerCredentialRevealHandler;
use PSN100\Admin\WorkerService;

require_once __DIR__ . '/MysqlTestCase.php';

final class WorkerCredentialRevealHandlerTest extends MysqlTestCase
{
    private WorkerCredentialRevealHandler $handler;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->database->exec(
            "INSERT INTO setting (id, refresh_token, npsso, scanning)
            VALUES (1, 'refresh-secret-token', 'npsso-secret-value', '1')"
        );

        $this->handler = new WorkerCredentialRevealHandler(new WorkerService($this->database));
    }

    public function testHandleRevealsRefreshTokenForExistingWorker(): void
    {
        $result = $this->handler->handle($this->createPostRequest([
            'worker_id' => '1',
            'credential' => 'refresh_token',
        ]));

        $this->assertTrue($result->isSuccess());
        $this->assertSame([
            'status' => 'ok',
            'credential' => 'refresh-secret-token',
        ], $result->toPayload());
    }

    public function testHandleRevealsNpssoForExistingWorker(): void
    {
        $result = $this->handler->handle($this->createPostRequest([
            'worker_id' => '1',
            'credential' => 'npsso',
        ]));

        $this->assertTrue($result->isSuccess());
        $this->assertSame(['status' => 'ok', 'credential' => 'npsso-secret-value'], $result->toPayload());
    }

    public function testHandleRejectsInvalidCredentialField(): void
    {
        $result = $this->handler->handle($this->createPostRequest([
            'worker_id' => '1',
            'credential' => 'password',
        ]));

        $this->assertFalse($result->isSuccess());
        $this->assertSame('Invalid worker credential request.', $result->getErrorMessage());
    }

    public function testHandleRejectsMissingWorker(): void
    {
        $result = $this->handler->handle($this->createPostRequest([
            'worker_id' => '99',
            'credential' => 'npsso',
        ]));

        $this->assertFalse($result->isSuccess());
        $this->assertSame('Worker not found.', $result->getErrorMessage());
    }

    /**
     * @param array<string, string> $postData
     */
    private function createPostRequest(array $postData): AdminRequest
    {
        return AdminRequest::fromGlobals(
            ['REQUEST_METHOD' => 'POST'],
            $postData,
        );
    }
}
