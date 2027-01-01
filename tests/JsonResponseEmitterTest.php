<?php

declare(strict_types=1);

use PSN100\JsonResponseEmitter;

require_once __DIR__ . '/TestCase.php';

final class JsonResponseEmitterTest extends TestCase
{
    protected function setUp(): void
    {
        http_response_code(200);
    }

    public function testRespondWithArrayPayloadOutputsJsonAndSetsStatusCode(): void
    {
        $emitter = new JsonResponseEmitter();
        $payload = [
            'status' => 'ok',
            'count' => 5,
        ];

        ob_start();
        $emitter->respond($payload, 202);
        $output = ob_get_clean();

        $this->assertSame(
            json_encode($payload, JSON_THROW_ON_ERROR),
            $output
        );
        $this->assertSame(202, http_response_code());
    }

    public function testAnAnswerThatCannotBeEncodedIsNotSent(): void
    {
        $output = null;
        ob_start();

        try {
            new JsonResponseEmitter()->respond(['invalid' => "\xB1"]);
        } catch (JsonException) {
            $output = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $this->assertSame('', $output);
    }
}
