<?php

declare(strict_types=1);

namespace App\Libraries\Metadata\Fields;

class SelectField implements FieldTypeInterface
{
    /**
     * Render select input.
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
        $selectedValues = $multiple
            ? (is_array($value) ? $value : [])
            : [$value];

        $html = '<div class="mb-3">';

        $html .= '<label class="form-label">';
        $html .= $label;
        $html .= '</label>';

        $html .= '<select'
            . ' class="form-select"'
            . ' name="' . $this->escape(
                $multiple ? $inputName . '[]' : $inputName
            ) . '"';

        if ($multiple) {
            $html .= ' multiple';
        }

        $html .= '>';

        if (! $multiple) {
            $html .= '<option value="">-- Select --</option>';
        }

        foreach ($field['options'] ?? [] as $option) {
            [$optionValue, $optionLabel] = $this->optionData($option);

            if ($optionValue === null) {
                continue;
            }

            $selected = in_array(
                $optionValue,
                $selectedValues,
                true
            );

            $html .= '<option'
                . ' value="' . $this->escape($optionValue) . '"';

            if ($selected) {
                $html .= ' selected';
            }

            $html .= '>';
            $html .= $this->escape($optionLabel);
            $html .= '</option>';
        }

        $html .= '</select>';

        if ($description !== '') {
            $html .= '<div class="form-text">';
            $html .= $description;
            $html .= '</div>';
        }

        $html .= '</div>';

        return $html;
    }

    /**
     * Normalize submitted select value.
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
     * Validate normalized select value.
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

        $allowedValues = [];

        foreach ($field['options'] ?? [] as $option) {
            [$optionValue] = $this->optionData($option);

            if ($optionValue !== null) {
                $allowedValues[] = $optionValue;
            }
        }

        if ($multiple) {
            if (! is_array($value)) {
                return ["{$path}: value must be a list of selections."];
            }

            if (! array_is_list($value)) {
                return ["{$path}: value must be a sequential list."];
            }

            if ($required && $value === []) {
                $errors[] = "{$path}: at least one selection is required.";
            }

            $seen = [];

            foreach ($value as $index => $item) {
                if (! is_string($item)) {
                    $errors[] = "{$path}.{$index}: selection must be text.";
                    continue;
                }

                if (! in_array($item, $allowedValues, true)) {
                    $errors[] = "{$path}.{$index}: invalid selection '{$item}'.";
                    continue;
                }

                if (isset($seen[$item])) {
                    $errors[] = "{$path}.{$index}: duplicate selection '{$item}'.";
                    continue;
                }

                $seen[$item] = true;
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
            return ["{$path}: selection must be text."];
        }

        if (! in_array($value, $allowedValues, true)) {
            $errors[] = "{$path}: invalid selection '{$value}'.";
        }

        return $errors;
    }

    /**
     * Return selected value for display.
     */
    public function display(
        mixed $value,
        array $field
    ): mixed {
        $options = [];

        foreach ($field['options'] ?? [] as $option) {
            [$optionValue, $optionLabel] = $this->optionData($option);

            if ($optionValue !== null) {
                $options[$optionValue] = $optionLabel;
            }
        }

        if (($field['multiple'] ?? false) === true) {
            if (! is_array($value)) {
                return [];
            }

            return array_values(array_map(
                static fn ($item) => $options[$item] ?? $item,
                $value
            ));
        }

        if ($value === null || $value === '') {
            return null;
        }

        return $options[$value] ?? $value;
    }

    /**
     * Convert option definition into value and label.
     *
     * Supports:
     * - "person"
     * - ["value" => "person", "label" => "Person"]
     *
     * @return array{0: ?string, 1: string}
     */
    private function optionData(mixed $option): array
    {
        if (is_string($option)) {
            return [$option, $option];
        }

        if (
            is_array($option)
            && isset($option['value'], $option['label'])
            && is_string($option['value'])
            && is_string($option['label'])
        ) {
            return [$option['value'], $option['label']];
        }

        return [null, ''];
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
