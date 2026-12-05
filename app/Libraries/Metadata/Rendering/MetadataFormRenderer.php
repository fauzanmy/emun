<?php

declare(strict_types=1);

namespace App\Libraries\Metadata\Rendering;

use App\Libraries\Metadata\Fields\FieldTypeRegistry;

class MetadataFormRenderer
{
    public function __construct(
        private readonly FieldTypeRegistry $fieldTypes
    ) {
    }

    /**
     * Render all fields belonging to a metadata schema.
     *
     * @param list<array<string, mixed>> $fields
     * @param array<string, mixed> $values
     */
    public function render(
        array $fields,
        array $values = []
    ): string {
        $html = '';

        foreach ($fields as $field) {
            $name = $field['name'] ?? null;
            $type = $field['type'] ?? null;

            if (! is_string($name) || ! is_string($type)) {
                continue;
            }

            $component = $this->fieldTypes->get($type);

            if (array_key_exists($name, $values)) {
                $value = $values[$name];
            } else {
                $value = $field['default'] ?? null;
            }

            $html .= $component->render(
                'metadata[' . $name . ']',
                $field,
                $value
            );
        }

        return $html;
    }
}