<?php

declare(strict_types=1);

namespace App\Libraries\Metadata\Fields;

class NumberField implements FieldTypeInterface
{
    /**
     * Render number input.
     */
    public function render(
        string $inputName,
        array $field,
        mixed $value = null
    ): string {
        $label = $this->escape((string) ($field['label'] ?? ''));
        $description = $this->escape(
            (string) ($field['description'] ?? '')
        );

        $attributes = '';

        if (isset($field['min'])) {
            $attributes .= ' min="' . $this->escape((string) $field['min']) . '"';
        }

        if (isset($field['max'])) {
            $attributes .= ' max="' . $this->escape((string) $field['max']) . '"';
        }

        $value = is_int($value) || is_float($value)
            ? (string) $value
            : '';

        $html = '<div class="mb-3">';

        $html .= '<label class="form-label">';
        $html .= $label;
        $html .= '</label>';

        $html .= '<input'
            . ' type="number"'
            . ' class="form-control"'
            . ' name="' . $this->escape($inputName) . '"'
            . ' step="any"'
            . $attributes
            . ' value="' . $this->escape($value) . '"'
            . '>';

        if ($description !== '') {
            $html .= '<div class="form-text">';
            $html .= $description;
            $html .= '</div>';
        }

        $html .= '</div>';

        return $html;
    }

    /**
     * Normalize submitted number.
     */
    public function normalize(
        mixed $value,
        array $field
    ): mixed {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if (! is_string($value)) {
            return $value;
        }

        $value = trim($value);

        if ($value === '' || ! is_numeric($value)) {
            return $value;
        }

        $number = (float) $value;

        if (! is_finite($number)) {
            return $value;
        }

        if (floor($number) === $number) {
            return (int) $number;
        }

        return $number;
    }

    /**
     * Validate normalized number.
     *
     * @return list<string>
     */
    public function validate(
        mixed $value,
        array $field,
        string $path
    ): array {
        $errors = [];

        $required = ($field['required'] ?? false) === true;

        if ($value === null || $value === '') {
            if ($required) {
                $errors[] = "{$path}: value is required.";
            }

            return $errors;
        }

        if (
            (! is_int($value) && ! is_float($value))
            || (is_float($value) && ! is_finite($value))
        ) {
            return ["{$path}: value must be a valid number."];
        }

        if (isset($field['min']) && $value < $field['min']) {
            $errors[] = "{$path}: minimum value is {$field['min']}.";
        }

        if (isset($field['max']) && $value > $field['max']) {
            $errors[] = "{$path}: maximum value is {$field['max']}.";
        }

        return $errors;
    }

    /**
     * Return raw number for display.
     */
    public function display(
        mixed $value,
        array $field
    ): mixed {
        return $value;
    }

    /**
     * Escape HTML output.
     */
    private function escape(string $value): string
    {
        return htmlspecialchars(
            $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }
}
