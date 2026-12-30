<?php

declare(strict_types=1);

namespace PSN100;

/**
 * The "Filter" menu and the "Sort by" box above a list. A change of any of them sends the form that they are in.
 */
final readonly class ListControlsRenderer
{
    /**
     * @param list<FilterCheckbox> $checkboxes
     */
    #[\NoDiscard]
    public function renderFilterMenu(array $checkboxes): string
    {
        $items = '';

        foreach ($checkboxes as $checkbox) {
            $name = Html::escape($checkbox->name);
            $label = Html::escape($checkbox->label);
            $checked = $checkbox->isChecked ? ' checked' : '';

            $items .= <<<HTML
                <li>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox"{$checked} value="true" data-auto-submit
                            id="filter-{$name}" name="{$name}">
                        <label class="form-check-label" for="filter-{$name}">{$label}</label>
                    </div>
                </li>
                HTML;
        }

        return <<<HTML
            <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown"
                aria-expanded="false">Filter</button>
            <ul class="dropdown-menu p-2">{$items}</ul>
            HTML;
    }

    /**
     * @param list<ListSort> $choices
     */
    #[\NoDiscard]
    public function renderSortBox(array $choices, ListSort $chosen): string
    {
        $options = '';

        foreach ($choices as $choice) {
            $options .= sprintf(
                '<option value="%s"%s>%s</option>',
                Html::escape((string) $choice->value),
                $choice === $chosen ? ' selected' : '',
                Html::escape($choice->getLabel())
            );
        }

        return <<<HTML
            <select class="form-select" name="sort" aria-label="Sort by" data-auto-submit>
                <option disabled>Sort by...</option>
                {$options}
            </select>
            HTML;
    }
}
