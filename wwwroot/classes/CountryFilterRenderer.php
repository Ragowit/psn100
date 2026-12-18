<?php

declare(strict_types=1);

namespace PSN100;

/**
 * Country dropdown that filters a player list. Choosing a country submits the
 * form; the other filters travel along as hidden inputs, and the page restarts at 1.
 */
final readonly class CountryFilterRenderer
{
    public function __construct(private string $allCountriesLabel = 'All countries')
    {
    }

    /**
     * @param array<string, int|string> $hiddenInputs
     */
    #[\NoDiscard]
    public function render(CountryFilterOptions $options, array $hiddenInputs = []): string
    {
        $hiddenInputsHtml = $this->renderHiddenInputs($hiddenInputs);
        $allSelected = $options->hasSelection() ? '' : ' selected';
        $allLabel = Html::escape($this->allCountriesLabel);
        $optionItems = implode(PHP_EOL, array_map($this->renderOption(...), $options->getOptions()));

        return <<<HTML
<form method="get" class="d-inline-flex align-items-center gap-2">
    {$hiddenInputsHtml}
    <label class="visually-hidden" for="countryFilter">Country</label>
    <select class="form-select form-select-sm w-auto" id="countryFilter" name="country"
        onchange="this.form.submit()">
        <option value=""{$allSelected}>{$allLabel}</option>
{$optionItems}
    </select>
    <noscript><button type="submit" class="btn btn-sm btn-outline-primary">Filter</button></noscript>
</form>
HTML;
    }

    private function renderOption(CountryFilterOption $option): string
    {
        $code = Html::escape($option->getCode());
        $name = Html::escape($option->getName());
        $selected = $option->isSelected() ? ' selected' : '';

        return "        <option value=\"{$code}\"{$selected}>{$name}</option>";
    }

    /**
     * @param array<string, int|string> $hiddenInputs
     */
    private function renderHiddenInputs(array $hiddenInputs): string
    {
        $inputs = [];

        foreach ($hiddenInputs as $name => $value) {
            if ($name === 'country' || $name === 'page') {
                continue;
            }

            $inputs[] = sprintf(
                '<input type="hidden" name="%s" value="%s">',
                Html::escape($name),
                Html::escape((string) $value)
            );
        }

        return implode(PHP_EOL, $inputs);
    }
}
