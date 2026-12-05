<?php

declare(strict_types=1);

namespace App\Libraries\Metadata\Fields;

use InvalidArgumentException;

class FieldTypeRegistry
{
    /**
     * Registered field type components.
     *
     * @var array<string, FieldTypeInterface>
     */
    private array $fieldTypes;

    public function __construct()
    {
        $this->fieldTypes = [
            'text' => new TextField(),
            'textarea' => new TextareaField(),
            'number' => new NumberField(),
            'date' => new DateField(),
            'select' => new SelectField(),
            'checkbox' => new CheckboxField(),
        ];

        // Repeater receives the same registry for its child fields.
        $this->fieldTypes['repeater'] = new RepeaterField(
            $this->fieldTypes
        );
    }

    /**
     * Get a field component by type.
     */
    public function get(string $type): FieldTypeInterface
    {
        if (! isset($this->fieldTypes[$type])) {
            throw new InvalidArgumentException(
                "Unsupported metadata field type: {$type}"
            );
        }

        return $this->fieldTypes[$type];
    }

    /**
     * Check whether a field type is registered.
     */
    public function has(string $type): bool
    {
        return isset($this->fieldTypes[$type]);
    }

    /**
     * Return all registered field type names.
     *
     * @return string[]
     */
    public function all(): array
    {
        return array_keys($this->fieldTypes);
    }
}