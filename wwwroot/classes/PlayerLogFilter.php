<?php

declare(strict_types=1);

namespace PSN100;

final readonly class PlayerLogFilter
{
    private function __construct(
        private PlayerLogSort $sort,
        /** @var list<string> */
        private array $platforms,
    ) {
    }

    /**
     * @param array<string, mixed> $parameters
     */
    #[\NoDiscard]
    public static function fromArray(array $parameters): self
    {
        $platforms = [];
        foreach (Platform::values() as $platform) {
            if (RequestParameter::toBool($parameters[$platform] ?? null)) {
                $platforms[] = $platform;
            }
        }

        return new self(
            PlayerLogSort::fromMixed($parameters['sort'] ?? null),
            $platforms |> array_unique(...) |> array_values(...),
        );
    }

    public function getSort(): PlayerLogSort
    {
        return $this->sort;
    }

    public function isSort(PlayerLogSort $sort): bool
    {
        return $this->sort === $sort;
    }

    public function isPlatformSelected(string $platform): bool
    {
        return in_array($platform, $this->platforms, true);
    }

    /**
     * @return list<string>
     */
    public function getPlatforms(): array
    {
        return $this->platforms;
    }

    public function hasPlatformFilters(): bool
    {
        return $this->platforms !== [];
    }
}
