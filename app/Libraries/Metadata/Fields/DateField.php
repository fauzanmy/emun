<?php

declare(strict_types=1);

namespace App\Libraries\Metadata\Fields;

use DateTimeImmutable;
use DateTimeZone;

class DateField implements FieldTypeInterface
{
    /**
     * Render date input.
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

        $value = is_string($value) ? $value : '';

        $html = '<div class="mb-3">';

        $html .= '<label class="form-label">';
        $html .= $label;
        $html .= '</label>';

        $html .= '<input'
            . ' type="date"'
            . ' class="form-control"'
            . ' name="' . $this->escape($inputName) . '"'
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
     * Normalize submitted date.
     *
     * Expected format: YYYY-MM-DD.
     */
    public function normalize(
        mixed $value,
        array $field
    ): mixed {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value)) {
            return $value;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * Validate normalized date.
     *
     * @return list<string>
     */
    public function validate(
        mixed $value,
        array $field,
        string $path
    ): array {
        $required = ($field['required'] ?? false) === true;

        if ($value === null || $value === '') {
            return $required
                ? ["{$path}: value is required."]
                : [];
        }

        if (! is_string($value)) {
            return ["{$path}: value must be a date string."];
        }

        if (! $this->isValidDate($value)) {
            return ["{$path}: date must use the valid YYYY-MM-DD format."];
        }

        return [];
    }

    /**
     * Return date value for display.
     */
    public function display(
        mixed $value,
        array $field
    ): mixed {
        return $value;
    }

    /**
     * Check strict YYYY-MM-DD date validity.
     */
    private function isValidDate(string $value): bool
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $value,
            new DateTimeZone('UTC')
        );

        if ($date === false) {
            return false;
        }

        $errors = DateTimeImmutable::getLastErrors();

        if (
            $errors !== false
            && (
                $errors['warning_count'] > 0
                || $errors['error_count'] > 0
            )
        ) {
            return false;
        }

        return $date->format('Y-m-d') === $value;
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
