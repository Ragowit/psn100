<?php

declare(strict_types=1);

require_once __DIR__ . '/Platform.php';
require_once __DIR__ . '/PlayerPlatformFilterOption.php';

readonly final class PlayerPlatformFilterOptions
{
    /**
     * @param PlayerPlatformFilterOption[] $options
     */
    private function __construct(private array $options)
    {
    }

    /**
     * @param callable(string):bool $selectionCallback
     */
    #[\NoDiscard]
    public static function fromSelectionCallback(callable $selectionCallback): self
    {
        return new self(
            array_map(
                static fn (Platform $platform): PlayerPlatformFilterOption => new PlayerPlatformFilterOption(
                    $platform->value,
                    $platform->label(),
                    (bool) $selectionCallback($platform->value)
                ),
                Platform::cases()
            )
        );
    }

    /**
     * @return PlayerPlatformFilterOption[]
     */
    public function getOptions(): array
    {
        return $this->options;
    }
}
