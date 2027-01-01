<?php

declare(strict_types=1);

namespace PSN100;

final readonly class JsonResponseEmitter
{
    /**
     * @param array<string, mixed>|\JsonSerializable $payload
     * @throws \JsonException
     */
    public function respond(array|\JsonSerializable $payload, int $statusCode = 200): void
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        header('Content-Type: application/json');
        http_response_code($statusCode);
        echo $json;
    }
}
