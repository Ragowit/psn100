<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\HttpMethod;
use PSN100\RequestParameter;
use RuntimeException;

final readonly class AdminRequest
{
    /** The IDs in the database are unsigned integers of four bytes. */
    private const int MAX_ID = 4294967295;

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
     * @return list<int> the IDs in a field that can have several, such as the rows that are ticked in a list
     */
    public function getPostIds(string $key): array
    {
        $values = $this->getPostValue($key);

        return is_array($values)
            ? array_values(array_filter(array_map(RequestParameter::toPositiveInt(...), $values)))
            : [];
    }

    /**
     * @param string $label what the field is called on the page
     * @throws RuntimeException with a message for the admin
     */
    public function requirePostId(string $key, string $label): int
    {
        $id = $this->getPostPositiveInt($key);

        if ($id === null || $id > self::MAX_ID) {
            throw new RuntimeException(sprintf('Fill in %s with a number.', $label));
        }

        return $id;
    }
}
