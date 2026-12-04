<?php

declare(strict_types=1);

namespace App\Libraries\Metadata\Fields;

class CheckboxField implements FieldTypeInterface
{
    /**
     * Render checkbox input.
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

        $checked = $value === true || $value === 1 || $value === '1';

        $html = '<div class="mb-3">';

        // Hidden input ensures an unchecked checkbox is submitted.
        $html .= '<input'
            . ' type="hidden"'
            . ' name="' . $this->escape($inputName) . '"'
            . ' value="0"'
            . '>';

        $html .= '<div class="form-check">';

        $html .= '<input'
            . ' type="checkbox"'
            . ' class="form-check-input"'
            . ' name="' . $this->escape($inputName) . '"'
            . ' value="1"';

        if ($checked) {
            $html .= ' checked';
        }

        $html .= '>';

        $html .= '<label class="form-check-label">';
        $html .= $label;
        $html .= '</label>';

        $html .= '</div>';

        if ($description !== '') {
            $html .= '<div class="form-text">';
            $html .= $description;
            $html .= '</div>';
        }

        $html .= '</div>';

        return $html;
    }

    /**
     * Normalize submitted checkbox value.
     *
     * Unchecked values become null so the metadata key
     * can be removed during metadata merging.
     */
    public function normalize(
        mixed $value,
        array $field
    ): mixed {
        if ($value === null || $value === false || $value === 0 || $value === '0' || $value === '') {
            return null;
        }

        if ($value === true || $value === 1 || $value === '1') {
            return true;
        }

        return $value;
    }

    /**
     * Validate normalized checkbox value.
     *
     * @return list<string>
     */
    public function validate(
        mixed $value,
        array $field,
        string $path
    ): array {
        if ($value === null) {
            if (($field['required'] ?? false) === true) {
                return ["{$path}: checkbox must be checked."];
            }

            return [];
        }

        if (! is_bool($value)) {
            return ["{$path}: value must be a boolean."];
        }

        if (
            ($field['required'] ?? false) === true
            && $value !== true
        ) {
            return ["{$path}: checkbox must be checked."];
        }

        return [];
    }

    /**
     * Return boolean value for display.
     */
    public function display(
        mixed $value,
        array $field
    ): mixed {
        return $value === true;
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
