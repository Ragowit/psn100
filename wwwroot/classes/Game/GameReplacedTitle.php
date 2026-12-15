<?php

declare(strict_types=1);

namespace PSN100\Game;

final readonly class GameReplacedTitle
{
    private function __construct(
        private int $id,
        private string $name,
        private string $platform,
        private ?string $region,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    public static function fromArray(array $row): self
    {
        $region = $row['region'] ?? null;
        if ($region !== null) {
            $region = ((string) $region) |> trim(...);
            if ($region === '') {
                $region = null;
            }
        }

        return new self(
            (int) ($row['id'] ?? 0),
            (string) ($row['name'] ?? ''),
            (string) ($row['platform'] ?? ''),
            $region
        );
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getPlatform(): string
    {
        return $this->platform;
    }

    public function getRegion(): ?string
    {
        return $this->region;
    }
}
