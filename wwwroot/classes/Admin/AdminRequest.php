<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\HttpMethod;
use RuntimeException;

final readonly class AdminRequest
{
    private HttpMethod $method;

    /**
     * @param array<string, mixed> $postData
     */
    public function __construct(
        string|HttpMethod $method,
        private array $postData,
    ) {
        $this->method = $method instanceof HttpMethod ? $method : HttpMethod::fromMixed($method);
    }

    /**
     * @param array<string, mixed> $serverData
     * @param array<string, mixed> $postData
     */
    #[\NoDiscard]
    public static function fromGlobals(array $serverData, array $postData): self
    {
        return new self(HttpMethod::fromServer($serverData), $postData);
    }

    public function isPost(): bool
    {
        return $this->method->isPost();
    }

    public function getPostValue(string $key): mixed
    {
        return $this->postData[$key] ?? null;
    }

    public function getPostString(string $key): string
    {
        $value = $this->getPostValue($key);

        if (!is_scalar($value)) {
            return '';
        }

        return ((string) $value) |> trim(...);
    }

    public function getPostInt(string $key): ?int
    {
        $value = $this->getPostValue($key);

        if (!is_scalar($value)) {
            return null;
        }

        $filtered = filter_var($value, FILTER_VALIDATE_INT);

        return $filtered === false ? null : (int) $filtered;
    }

    public function getPostPositiveInt(string $key): ?int
    {
        $number = $this->getPostInt($key);

        if ($number === null || $number <= 0) {
            return null;
        }

        return $number;
    }

    /**
     * @param string $label what the field is called on the page
     * @throws RuntimeException with a message for the admin
     */
    public function requirePostId(string $key, string $label): int
    {
        return $this->getPostPositiveInt($key)
            ?? throw new RuntimeException(sprintf('Fill in %s with a number.', $label));
    }
}
