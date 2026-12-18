<?php

declare(strict_types=1);

namespace PSN100;

/**
 * Countries offered in the country dropdown on the leaderboards and the game
 * leaderboard/recent players pages, sorted by name with Unknown last.
 */
final readonly class CountryFilterOptions
{
    /**
     * @param list<CountryFilterOption> $options
     */
    private function __construct(
        private array $options,
        private bool $hasSelection,
    ) {
    }

    /**
     * @param list<string> $countryCodes
     */
    #[\NoDiscard]
    public static function fromCountryCodes(array $countryCodes, ?string $selectedCountry, Utility $utility): self
    {
        $selectedCode = PlayerCountryCode::normalize($selectedCountry);
        $selectedCode = $selectedCode !== null && preg_match('/^[a-z]{2}$/', $selectedCode) === 1
            ? $selectedCode
            : null;
        $codes = [];

        foreach ($countryCodes as $countryCode) {
            $code = PlayerCountryCode::normalize($countryCode);

            if ($code !== null && preg_match('/^[a-z]{2}$/', $code) === 1) {
                $codes[$code] = true;
            }
        }

        // Keep a country chosen by URL in the list, so the dropdown shows what is filtered.
        if ($selectedCode !== null) {
            $codes[$selectedCode] = true;
        }

        $options = [];

        foreach (array_keys($codes) as $code) {
            $name = PlayerCountryCode::isUnknown($code) ? 'Unknown' : $utility->getCountryName($code);
            $options[] = new CountryFilterOption((string) $code, $name, $code === $selectedCode);
        }

        usort($options, static function (CountryFilterOption $left, CountryFilterOption $right): int {
            $leftUnknown = PlayerCountryCode::isUnknown($left->getCode());
            $rightUnknown = PlayerCountryCode::isUnknown($right->getCode());

            if ($leftUnknown !== $rightUnknown) {
                return $leftUnknown ? 1 : -1;
            }

            return strcasecmp($left->getName(), $right->getName());
        });

        return new self($options, $selectedCode !== null);
    }

    /**
     * @return list<CountryFilterOption>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    public function hasSelection(): bool
    {
        return $this->hasSelection;
    }
}
