<?php

declare(strict_types=1);

use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\PsnHttpTransport;

/**
 * Answers requests with the queued responses, in order, and records what was asked for.
 */
final class FakePsnHttpTransport implements PsnHttpTransport
{
    /** @var list<string> */
    public array $urls = [];

    /** @var list<array<string, string>> */
    public array $headers = [];

    /** @var list<array<string, string>> The forms that were posted. */
    public array $forms = [];

    /** @param list<PsnHttpResponse|PsnConnectionException> $answers */
    public function __construct(private array $answers)
    {
    }

    /**
     * @param array<array-key, mixed> $payload
     * @param array<string, string> $headers
     */
    public static function json(array $payload, int $statusCode = 200, array $headers = []): PsnHttpResponse
    {
        return new PsnHttpResponse($statusCode, $headers, json_encode($payload, JSON_THROW_ON_ERROR));
    }

    #[\Override]
    public function get(string $url, array $headers): PsnHttpResponse
    {
        $this->urls[] = $url;
        $this->headers[] = $headers;
        $answer = array_shift($this->answers) ?? throw new LogicException('Unexpected request: ' . $url);

        return $answer instanceof PsnHttpResponse ? $answer : throw $answer;
    }

    #[\Override]
    public function post(string $url, array $headers, array $form): PsnHttpResponse
    {
        $this->forms[] = $form;

        return $this->get($url, $headers);
    }
}
