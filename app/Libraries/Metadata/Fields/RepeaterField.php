<?php

declare(strict_types=1);

namespace App\Libraries\Metadata\Fields;

class RepeaterField implements FieldTypeInterface
{
    /**
     * Supported child field components.
     *
     * @param array<string, FieldTypeInterface> $fieldTypes
     */
    public function __construct(
        private readonly array $fieldTypes
    ) {
    }

    /**
     * Render repeater rows.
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

        $rows = is_array($value) && array_is_list($value)
            ? $value
            : [];

        // Always provide one empty row for adding another entry.
        $rows[] = [];

        $html = '<div class="mb-3">';
        $html .= '<label class="form-label">';
        $html .= $label;
        $html .= '</label>';

        $html .= '<div class="repeater-field">';

        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                $row = [];
            }

            $html .= '<div class="repeater-row border rounded p-3 mb-3">';

            foreach ($field['fields'] ?? [] as $childField) {
                $childName = $childField['name'] ?? null;
                $childType = $childField['type'] ?? null;

                if (
                    ! is_string($childName)
                    || ! is_string($childType)
                    || ! isset($this->fieldTypes[$childType])
                ) {
                    continue;
                }

                $component = $this->fieldTypes[$childType];

                $childInputName = $inputName
                    . '[' . $index . ']'
                    . '[' . $childName . ']';

                $childValue = $row[$childName] ?? null;

                $html .= $component->render(
                    $childInputName,
                    $childField,
                    $childValue
                );
            }

            $html .= '</div>';
        }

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
     * Normalize repeater rows and their child values.
     */
    public function normalize(
        mixed $value,
        array $field
    ): mixed {
        if ($value === null || $value === '') {
            return [];
        }

        if (! is_array($value) || ! array_is_list($value)) {
            return $value;
        }

        $normalizedRows = [];

        foreach ($value as $row) {
            if (! is_array($row) || array_is_list($row)) {
                $normalizedRows[] = $row;
                continue;
            }

            $normalizedRow = [];

            foreach ($field['fields'] ?? [] as $childField) {
                $childName = $childField['name'] ?? null;
                $childType = $childField['type'] ?? null;

                if (
                    ! is_string($childName)
                    || ! is_string($childType)
                    || ! isset($this->fieldTypes[$childType])
                ) {
                    continue;
                }

                $component = $this->fieldTypes[$childType];

                $childValue = $row[$childName] ?? null;

                $normalizedRow[$childName] = $component->normalize(
                    $childValue,
                    $childField
                );
            }

            // Remove completely empty rows.
            if (! $this->isEmptyRow($normalizedRow)) {
                $normalizedRows[] = $normalizedRow;
            }
        }

        return array_values($normalizedRows);
    }

    /**
     * Validate repeater rows and child fields.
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
        $maxItems = (int) ($field['max_items'] ?? 50);

        if (! is_array($value) || ! array_is_list($value)) {
            return ["{$path}: value must be a list of rows."];
        }

        if ($required && $value === []) {
            $errors[] = "{$path}: at least one row is required.";
        }

        if (count($value) > $maxItems) {
            $errors[] = "{$path}: maximum number of rows is {$maxItems}.";
        }

        foreach ($value as $index => $row) {
            $rowPath = "{$path}.{$index}";

            if (! is_array($row) || array_is_list($row)) {
                $errors[] = "{$rowPath}: row must be an object.";
                continue;
            }

            foreach ($field['fields'] ?? [] as $childField) {
                $childName = $childField['name'] ?? null;
                $childType = $childField['type'] ?? null;

                if (
                    ! is_string($childName)
                    || ! is_string($childType)
                    || ! isset($this->fieldTypes[$childType])
                ) {
                    $errors[] = "{$rowPath}: unsupported subfield definition.";
                    continue;
                }

                $component = $this->fieldTypes[$childType];

                $childValue = $row[$childName] ?? null;

                $childErrors = $component->validate(
                    $childValue,
                    $childField,
                    "{$rowPath}.{$childName}"
                );

                $errors = array_merge($errors, $childErrors);
            }
        }

        return $errors;
    }

    /**
     * Return repeater rows with display-ready child values.
     */
    public function display(
        mixed $value,
        array $field
    ): mixed {
        if (! is_array($value) || ! array_is_list($value)) {
            return [];
        }

        $displayRows = [];

        foreach ($value as $row) {
            if (! is_array($row) || array_is_list($row)) {
                continue;
            }

            $displayRow = [];

            foreach ($field['fields'] ?? [] as $childField) {
                $childName = $childField['name'] ?? null;
                $childType = $childField['type'] ?? null;

                if (
                    ! is_string($childName)
                    || ! is_string($childType)
                    || ! isset($this->fieldTypes[$childType])
                ) {
                    continue;
                }

                $component = $this->fieldTypes[$childType];

                $displayRow[$childName] = $component->display(
                    $row[$childName] ?? null,
                    $childField
                );
            }

            $displayRows[] = $displayRow;
        }

        return $displayRows;
    }

    /**
     * Determine whether a normalized row is completely empty.
     */
    private function isEmptyRow(array $row): bool
    {
        foreach ($row as $value) {
            if ($value !== null && $value !== '' && $value !== []) {
                return false;
            }
        }

        return true;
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
