<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

/**
 * Typed access to a decoded JSON object from Sony.
 */
final readonly class PsnPayload
{
    /**
     * @param array<array-key, mixed> $data
     */
    public function __construct(private array $data)
    {
    }

    /**
     * Sony leaves out fields that have no value.
     */
    public function string(string $field): string
    {
        $value = $this->data[$field] ?? null;

        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : '';
    }

    public function requiredString(string $field): string
    {
        $value = $this->string($field);

        return $value !== '' ? $value : throw $this->invalid($field);
    }

    /**
     * Like requiredString(), but the text may be empty.
     */
    public function requiredText(string $field): string
    {
        $value = $this->data[$field] ?? null;

        return is_string($value) ? $value : throw $this->invalid($field);
    }

    public function requiredInt(string $field): int
    {
        $value = $this->data[$field] ?? null;

        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        return is_int($value) ? $value : throw $this->invalid($field);
    }

    public function requiredBool(string $field): bool
    {
        $value = $this->data[$field] ?? null;

        return is_bool($value) ? $value : throw $this->invalid($field);
    }

    public function requiredObject(string $field): self
    {
        $value = $this->data[$field] ?? null;

        return is_array($value) ? new self($value) : throw $this->invalid($field);
    }

    /**
     * @return list<self>
     */
    public function requiredObjects(string $field): array
    {
        $value = $this->data[$field] ?? null;

        if (!is_array($value)) {
            throw $this->invalid($field);
        }

        $objects = [];
        foreach ($value as $item) {
            $objects[] = is_array($item) ? new self($item) : throw $this->invalid($field);
        }

        return $objects;
    }

    /**
     * @return list<self> Empty when the field is missing.
     */
    public function objects(string $field): array
    {
        return isset($this->data[$field]) ? $this->requiredObjects($field) : [];
    }

    public function nullableInt(string $field): ?int
    {
        return isset($this->data[$field]) ? $this->requiredInt($field) : null;
    }

    private function invalid(string $field): PsnInvalidResponseException
    {
        return new PsnInvalidResponseException(sprintf(
            'PlayStation API response has a missing or invalid "%s".',
            $field,
        ));
    }
}
