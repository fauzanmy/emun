<?php

declare(strict_types=1);

namespace App\Libraries\Metadata\Fields;

class TextareaField implements FieldTypeInterface
{
    /**
     * Render textarea input.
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

        $maxLength = (int) ($field['max_length'] ?? 10000);
        $value = is_string($value) ? $value : '';

        $html = '<div class="mb-3">';

        $html .= '<label class="form-label">';
        $html .= $label;
        $html .= '</label>';

        $html .= '<textarea'
            . ' class="form-control"'
            . ' name="' . $this->escape($inputName) . '"'
            . ' maxlength="' . $maxLength . '"'
            . ' rows="4"'
            . '>';

        $html .= $this->escape($value);
        $html .= '</textarea>';

        if ($description !== '') {
            $html .= '<div class="form-text">';
            $html .= $description;
            $html .= '</div>';
        }

        $html .= '</div>';

        return $html;
    }

    /**
     * Normalize submitted textarea value.
     */
    public function normalize(
        mixed $value,
        array $field
    ): mixed {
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
     * Validate normalized textarea value.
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
        $maxLength = (int) ($field['max_length'] ?? 10000);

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
