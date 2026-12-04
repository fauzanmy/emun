<?php

declare(strict_types=1);

namespace App\Libraries\Metadata\Fields;

class TextField implements FieldTypeInterface
{
    /**
     * Render text input.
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

        $multiple = ($field['multiple'] ?? false) === true;
        $maxLength = (int) ($field['max_length'] ?? 255);

        $html = '<div class="mb-3">';

        $html .= '<label class="form-label">';
        $html .= $label;
        $html .= '</label>';

        if ($multiple) {
            $values = is_array($value) ? $value : [];

            // Always provide one empty input for adding another value.
            $values[] = '';

            foreach ($values as $item) {
                $item = is_scalar($item) ? (string) $item : '';

                $html .= '<input'
                    . ' type="text"'
                    . ' class="form-control mb-2"'
                    . ' name="' . $this->escape($inputName . '[]') . '"'
                    . ' maxlength="' . $maxLength . '"'
                    . ' value="' . $this->escape($item) . '"'
                    . '>';
            }
        } else {
            $value = is_scalar($value) ? (string) $value : '';

            $html .= '<input'
                . ' type="text"'
                . ' class="form-control"'
                . ' name="' . $this->escape($inputName) . '"'
                . ' maxlength="' . $maxLength . '"'
                . ' value="' . $this->escape($value) . '"'
                . '>';
        }

        if ($description !== '') {
            $html .= '<div class="form-text">';
            $html .= $description;
            $html .= '</div>';
        }

        $html .= '</div>';

        return $html;
    }

    /**
     * Normalize submitted text.
     */
    public function normalize(
        mixed $value,
        array $field
    ): mixed {
        $multiple = ($field['multiple'] ?? false) === true;

        if ($multiple) {
            if ($value === null || $value === '') {
                return [];
            }

            if (! is_array($value)) {
                return $value;
            }

            $normalized = [];

            foreach ($value as $item) {
                if (! is_string($item)) {
                    $normalized[] = $item;
                    continue;
                }

                $item = trim($item);

                if ($item !== '') {
                    $normalized[] = $item;
                }
            }

            return array_values($normalized);
        }

        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            return $value;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * Validate normalized text.
     *
     * @return list<string>
     */
    public function validate(
        mixed $value,
        array $field,
        string $path
    ): array {
        $errors = [];

        $multiple = ($field['multiple'] ?? false) === true;
        $required = ($field['required'] ?? false) === true;
        $maxLength = (int) ($field['max_length'] ?? 255);

        if ($multiple) {
            if (! is_array($value)) {
                return ["{$path}: value must be a list of text values."];
            }

            if (! array_is_list($value)) {
                return ["{$path}: value must be a sequential list."];
            }

            if ($required && $value === []) {
                $errors[] = "{$path}: at least one value is required.";
            }

            foreach ($value as $index => $item) {
                if (! is_string($item)) {
                    $errors[] = "{$path}.{$index}: value must be text.";
                    continue;
                }

                if ($this->length($item) > $maxLength) {
                    $errors[] = "{$path}.{$index}: maximum length is {$maxLength} characters.";
                }
            }

            return $errors;
        }

        if ($value === null || $value === '') {
            if ($required) {
                $errors[] = "{$path}: value is required.";
            }

            return $errors;
        }

        if (! is_string($value)) {
            return ["{$path}: value must be text."];
        }

        if ($this->length($value) > $maxLength) {
            $errors[] = "{$path}: maximum length is {$maxLength} characters.";
        }

        return $errors;
    }

    /**
     * Return raw value for display.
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

    /**
     * Count characters, including multibyte UTF-8 characters.
     */
    private function length(string $value): int
    {
        return function_exists('mb_strlen')
            ? mb_strlen($value, 'UTF-8')
            : strlen($value);
    }
}
