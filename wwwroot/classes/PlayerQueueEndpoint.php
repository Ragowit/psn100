<?php

declare(strict_types=1);

require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/PlayerQueueController.php';
require_once __DIR__ . '/PlayerQueueResponse.php';
require_once __DIR__ . '/JsonResponseEmitter.php';

final readonly class PlayerQueueEndpoint
{
    private function __construct(
        private PlayerQueueController $controller,
        private JsonResponseEmitter $jsonResponder,
    ) {
    }

    #[\NoDiscard]
    public static function create(PlayerQueueController $controller, JsonResponseEmitter $jsonResponder): self
    {
        return new self($controller, $jsonResponder);
    }

    #[\NoDiscard]
    public static function fromDatabase(Database $database): self
    {
        $controller = PlayerQueueController::create($database);
        $responder = new JsonResponseEmitter();

        return self::create($controller, $responder);
    }

    /**
     * @param array<string, mixed> $requestData
     * @param array<string, mixed> $serverData
     */
    public function handleAddToQueue(array $requestData, array $serverData): void
    {
        $response = $this->controller->handleAddToQueue($requestData, $serverData);

        $this->jsonResponder->respond($response->toArray(), $response->getHttpStatusCode());
    }

    /**
     * @param array<string, mixed> $requestData
     * @param array<string, mixed> $serverData
     */
    public function handleQueuePosition(array $requestData, array $serverData): void
    {
        $response = $this->controller->handleQueuePosition($requestData, $serverData);

        $this->jsonResponder->respond($response->toArray(), $response->getHttpStatusCode());
    }
}
