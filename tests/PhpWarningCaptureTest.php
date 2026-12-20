<?php

declare(strict_types=1);

use PSN100\PhpWarningCapture;

final class PhpWarningCaptureTest extends TestCase
{
    public function testReturnsTheOperationResult(): void
    {
        $this->assertSame(42, PhpWarningCapture::run(static fn (): int => 42));
    }

    public function testTurnsAWarningIntoAnErrorExceptionWithThePhpMessage(): void
    {
        $missing = sys_get_temp_dir() . '/psn100-missing-' . uniqid('', true) . '/file.txt';

        try {
            (void) PhpWarningCapture::run(static fn (): string|false => file_get_contents($missing));
            $this->fail('Expected ErrorException.');
        } catch (ErrorException $exception) {
            $this->assertStringContainsString('No such file or directory', $exception->getMessage());
            $this->assertSame(E_WARNING, $exception->getSeverity());
        }
    }

    public function testRestoresThePreviousErrorHandler(): void
    {
        $marker = static fn (): bool => true;
        set_error_handler($marker);

        try {
            (void) PhpWarningCapture::run(static fn (): int => 1);

            try {
                (void) PhpWarningCapture::run(static function (): never {
                    trigger_error('boom', E_USER_WARNING);
                    throw new LogicException('unreachable');
                });
            } catch (ErrorException) {
            }

            $current = set_error_handler(null);
            $this->assertSame($marker, $current);
        } finally {
            restore_error_handler();
            restore_error_handler();
        }
    }
}
