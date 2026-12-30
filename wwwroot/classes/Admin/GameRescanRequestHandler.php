<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\ExecutionEnvironmentConfigurator;
use PSN100\HttpMethod;
use RuntimeException;
use Throwable;

/**
 * Rescans a game and tells the page about it along the way, with one JSON object per line.
 */
final readonly class GameRescanRequestHandler
{
    public function __construct(private GameRescanService $gameRescanService)
    {
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        return new self(GameRescanService::fromDatabase(
            $database,
            static fn (string $message) => self::sendEvent(AdminStreamEventType::Log, ['message' => $message])
        ));
    }

    /**
     * @param array<string, mixed> $postData
     * @param array<string, mixed> $serverData
     */
    public function handleRequest(array $postData, array $serverData): void
    {
        if (!HttpMethod::fromServer($serverData)->isPost()) {
            $this->sendJsonResponse(405, [
                'success' => false,
                'error' => 'Method not allowed.',
            ]);

            return;
        }

        $gameId = $this->resolveGameId($postData['game'] ?? null);

        if ($gameId === null) {
            $this->sendJsonResponse(400, [
                'success' => false,
                'error' => 'Please provide a valid game id.',
            ]);

            return;
        }

        $this->prepareStreamResponse();
        $onProgress = static fn (int $percent, string $message) => self::sendEvent(
            AdminStreamEventType::Progress,
            ['progress' => $percent, 'message' => $message]
        );
        $onProgress(0, 'Preparing rescan…');

        try {
            $changes = $this->gameRescanService->rescan($gameId, $onProgress);
        } catch (RuntimeException $exception) {
            self::sendError($exception->getMessage());

            return;
        } catch (Throwable $exception) {
            error_log((string) $exception);
            self::sendError('An unexpected error occurred while rescanning the game.');

            return;
        }

        self::sendEvent(AdminStreamEventType::Complete, [
            'success' => true,
            'progress' => 100,
            'message' => sprintf('Game %d has been rescanned.', $gameId),
            'differences' => $changes,
        ]);
    }

    private function resolveGameId(mixed $rawGameId): ?int
    {
        if (is_array($rawGameId)) {
            return null;
        }

        $rawGameId = ((string) $rawGameId) |> trim(...);

        if ($rawGameId === '' || !ctype_digit($rawGameId)) {
            return null;
        }

        return (int) $rawGameId;
    }

    private static function sendError(string $message): void
    {
        self::sendEvent(AdminStreamEventType::Error, ['success' => false, 'progress' => 100, 'error' => $message]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function sendEvent(AdminStreamEventType $type, array $payload): void
    {
        echo json_encode(['type' => $type, ...$payload], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), "\n";

        // Ensure enough data is flushed to the client for intermediaries that buffer
        // small chunks (for example, when using FastCGI). The extra whitespace is
        // ignored by the client, but it helps deliver each progress update promptly.
        echo str_repeat(' ', 2048), "\n";

        if (function_exists('ob_flush')) {
            @ob_flush();
        }

        flush();
    }

    private function prepareStreamResponse(): void
    {
        ExecutionEnvironmentConfigurator::create()
            ->enableUnlimitedExecution()
            ->enableIgnoreUserAbort()
            ->configure();

        header('Content-Type: application/x-ndjson; charset=utf-8');
        header('Cache-Control: no-cache');
        header('X-Accel-Buffering: no');

        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }

        while (ob_get_level() > 0) {
            ob_end_flush();
        }

        ob_implicit_flush(true);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function sendJsonResponse(int $statusCode, array $payload): void
    {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($statusCode);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    }
}
