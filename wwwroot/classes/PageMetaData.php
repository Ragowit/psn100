<?php

declare(strict_types=1);

namespace PSN100;

final readonly class PageMetaData
{
    private ?string $title;
    private ?string $description;
    private ?string $image;
    private ?string $url;

    public function __construct(
        ?string $title = null,
        ?string $description = null,
        ?string $image = null,
        ?string $url = null,
    ) {
        $this->title = self::normalize($title);
        $this->description = self::normalize($description);
        $this->image = self::normalize($image);
        $this->url = self::normalize($url);
    }

    #[\NoDiscard]
    public function withTitle(?string $title): self
    {
        return clone($this, ['title' => self::normalize($title)]);
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    #[\NoDiscard]
    public function withDescription(?string $description): self
    {
        return clone($this, ['description' => self::normalize($description)]);
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    #[\NoDiscard]
    public function withImage(?string $image): self
    {
        return clone($this, ['image' => self::normalize($image)]);
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    #[\NoDiscard]
    public function withUrl(?string $url): self
    {
        return clone($this, ['url' => self::normalize($url)]);
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function isEmpty(): bool
    {
        return $this->title === null
            && $this->description === null
            && $this->image === null
            && $this->url === null;
    }

    private static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = $value |> trim(...);

        return $trimmed === '' ? null : $trimmed;
    }
}
