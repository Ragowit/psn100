<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * An IGDB game as a visitor named it: by id, or by the slug in its igdb.com URL.
 */
final readonly class IgdbReference
{
    private const string URL_PATTERN = '~^https?://(?:www\.)?igdb\.com/games/([a-z0-9-]{1,200})(?:[/?#].*)?$~i';

    private function __construct(
        public ?int $id,
        public ?string $slug,
    ) {
    }

    #[\NoDiscard]
    public static function forId(int $id): self
    {
        if ($id <= 0 || $id > 4294967295) {
            throw new \InvalidArgumentException('IGDB ID out of range.');
        }

        return new self($id, null);
    }

    /**
     * Accepts "7334" or "https://www.igdb.com/games/bloodborne".
     */
    #[\NoDiscard]
    public static function tryParse(string $input): ?self
    {
        $value = trim($input);
        if ($value === '' || mb_strlen($value) > 255) {
            return null;
        }

        if (ctype_digit($value) && strlen($value) <= 10) {
            $id = (int) $value;

            return $id > 0 && $id <= 4294967295 ? new self($id, null) : null;
        }

        if (preg_match(self::URL_PATTERN, $value, $matches) === 1) {
            return new self(null, strtolower($matches[1]));
        }

        return null;
    }

    /**
     * Stored form: "id:7334" or "slug:bloodborne". A slug can be all digits ("1942"), so the prefix matters.
     */
    #[\NoDiscard]
    public static function fromStorage(string $value): ?self
    {
        if (preg_match('/^id:([0-9]{1,10})$/', $value, $matches) === 1) {
            $id = (int) $matches[1];

            return $id > 0 && $id <= 4294967295 ? new self($id, null) : null;
        }

        if (preg_match('/^slug:([a-z0-9-]{1,200})$/', $value, $matches) === 1) {
            return new self(null, $matches[1]);
        }

        return null;
    }

    public function toStorage(): string
    {
        return $this->id !== null ? 'id:' . $this->id : 'slug:' . (string) $this->slug;
    }

    public function toDisplay(): string
    {
        return $this->id !== null ? (string) $this->id : 'https://www.igdb.com/games/' . (string) $this->slug;
    }
}
