<?php

declare(strict_types=1);

use Dom\Element;
use Dom\HTMLDocument;

/**
 * What a browser sends when somebody presses the button of a form on a page.
 */
final readonly class PageForm
{
    /**
     * @param string $selector a CSS selector for something in the form
     * @return array<string, string|list<string>> the values by the names of the fields
     */
    public static function read(string $html, string $selector): array
    {
        $form = HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector($selector)?->closest('form')
            ?? throw new RuntimeException("There is no form with {$selector}.");
        $fields = [];

        foreach ($form->querySelectorAll('input[name], select[name], textarea[name]') as $field) {
            $name = (string) $field->getAttribute('name');
            $value = self::readValue($field);

            if ($value === null) {
                continue;
            }

            if (str_ends_with($name, '[]')) {
                $fields[substr($name, 0, -2)][] = $value;
            } else {
                $fields[$name] = $value;
            }
        }

        return $fields;
    }

    private static function readValue(Element $field): ?string
    {
        return match (true) {
            $field->localName === 'textarea' => $field->textContent,
            $field->localName === 'select' => ($field->querySelector('option[selected]')
                ?? $field->querySelector('option'))?->getAttribute('value'),
            $field->getAttribute('type') === 'checkbox' && !$field->hasAttribute('checked') => null,
            default => (string) $field->getAttribute('value'),
        };
    }
}
