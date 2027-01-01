<?php

declare(strict_types=1);

use PSN100\Admin\AdminUserRepository;

require_once __DIR__ . '/MysqlTestCase.php';

final class AdminUserRepositoryTest extends MysqlTestCase
{
    private AdminUserRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new AdminUserRepository($this->database);
    }

    public function testHasAnyAdminReturnsFalseWhenTableIsEmpty(): void
    {
        $this->assertFalse($this->repository->hasAnyAdmin());
    }

    public function testHasAnyAdminReturnsTrueWhenAtLeastOneUserExists(): void
    {
        $this->insertAdmin('admin', 'secret');

        $this->assertTrue($this->repository->hasAnyAdmin());
    }

    public function testVerifyCredentialsAcceptsMatchingPassword(): void
    {
        $this->insertAdmin('admin-user', 'secret-password');

        $this->assertTrue($this->repository->verifyCredentials('admin-user', 'secret-password'));
    }

    public function testVerifyCredentialsRejectsInvalidPasswordOrUnknownUser(): void
    {
        $this->insertAdmin('admin-user', 'secret-password');

        $this->assertFalse($this->repository->verifyCredentials('admin-user', 'wrong-password'));
        $this->assertFalse($this->repository->verifyCredentials('missing-user', 'secret-password'));
        $this->assertFalse($this->repository->verifyCredentials('', 'secret-password'));
    }

    private function insertAdmin(string $username, string $password): void
    {
        $this->fixture->insert(
            'admin_user',
            ['username' => $username, 'password_hash' => password_hash($password, PASSWORD_DEFAULT)]
        );
    }
}
