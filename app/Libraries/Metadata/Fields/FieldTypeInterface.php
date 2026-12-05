<?php

declare(strict_types=1);

namespace App\Libraries\Metadata\Fields;

interface FieldTypeInterface
{
    /**
     * Render the field as HTML.
     */
    public function render(
        string $inputName,
        array $field,
        mixed $value = null
    ): string;

    /**
     * Normalize submitted value.
     */
    public function normalize(
        mixed $value,
        array $field
    ): mixed;

    /**
     * Validate normalized value.
     *
     * @return list<string>
     */
    public function validate(
        mixed $value,
        array $field,
        string $path
    ): array;

    /**
     * Return a value suitable for display.
     */
    public function display(
        mixed $value,
        array $field
    ): mixed;
}
