<?php

declare(strict_types=1);

namespace PSN100;

use InvalidArgumentException;

final readonly class MaintenancePageStylesheet
{
    private function __construct(
        private string $href,
        private string $rel = 'stylesheet',
        private ?string $integrity = null,
        private ?string $crossorigin = null,
    ) {
    }

    #[\NoDiscard]
    public static function create(
        string $href,
        string $rel = 'stylesheet',
        ?string $integrity = null,
        ?string $crossorigin = null
    ): self {
        return new self($href, $rel, $integrity, $crossorigin);
    }

    #[\NoDiscard]
    public static function bootstrap(string $version = BootstrapAssets::VERSION): self
    {
        if ($version !== BootstrapAssets::VERSION) {
            throw new InvalidArgumentException(sprintf('Unsupported Bootstrap version: %s', $version));
        }

        return new self(BootstrapAssets::stylesheetUrl());
    }

    public function getHref(): string
    {
        return $this->href;
    }

    public function getRel(): string
    {
        return $this->rel;
    }

    public function getIntegrity(): ?string
    {
        return $this->integrity;
    }

    public function getCrossorigin(): ?string
    {
        return $this->crossorigin;
    }
}
