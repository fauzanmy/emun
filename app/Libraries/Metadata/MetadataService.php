<?php

declare(strict_types=1);

namespace App\Libraries\Metadata;

use App\Libraries\Metadata\Fields\FieldTypeRegistry;
use JsonException;

/**
 * Coordinates metadata schema lookup, normalization, validation,
 * and merging of existing metadata with submitted values.
 */
class MetadataService
{
    public function __construct(
        private readonly MetadataSchemaManager $schemaManager,
        private readonly FieldTypeRegistry $fieldTypes
    ) {
    }

    /**
     * Find a schema.
     *
     * Inactive schemas are returned only when explicitly requested.
     *
     * @return array<string, mixed>|null
     */
    public function getSchema(
        string $schemaKey,
        bool $includeInactive = false
    ): ?array {
        if ($includeInactive) {
            return $this->schemaManager->get($schemaKey);
        }

        return $this->schemaManager->getActive($schemaKey);
    }

    /**
     * Return the fields belonging to a schema.
     *
     * @return list<array<string, mixed>>
     */
    public function getFields(
        string $schemaKey,
        bool $includeInactive = false
    ): array {
        $schema = $this->getSchema($schemaKey, $includeInactive);

        if ($schema === null) {
            return [];
        }

        return $schema['fields'] ?? [];
    }

    /**
     * Normalize submitted metadata, merge it with existing metadata,
     * and validate the resulting values.
     *
     * Submitted fields that are absent retain their existing values.
     * Submitted empty fields are removed.
     * Existing unknown metadata keys are preserved.
     *
     * Required top-level fields are enforced only when
     * $validateRequired is true. Required repeater subfields are
     * still enforced when their row contains data.
     *
     * Inactive schemas can only be used when $allowInactive is true.
     *
     * @param array<string, mixed> $submitted
     * @param array<string, mixed> $existing
     *
     * @return array{
     *     metadata: array<string, mixed>,
     *     errors: list<string>,
     *     schema: array<string, mixed>|null
     * }
     */
    public function prepare(
        string $schemaKey,
        array $submitted,
        array $existing = [],
        bool $validateRequired = false,
        bool $allowInactive = false
    ): array {
        $schema = $this->getSchema($schemaKey, $allowInactive);

        if ($schema === null) {
            return [
                'metadata' => $this->sanitizeMetadata($existing),
                'errors' => [
                    "Metadata schema '{$schemaKey}' does not exist or is not active.",
                ],
                'schema' => null,
            ];
        }

        $metadata = $this->sanitizeMetadata($existing);

        if (! $this->isMetadataMap($submitted)) {
            return [
                'metadata' => $metadata,
                'errors' => ['Submitted metadata must be an object.'],
                'schema' => $schema,
            ];
        }

        $fields = $schema['fields'] ?? [];

        /*
         * Normalize only fields explicitly submitted.
         *
         * This is important for partial updates: fields not included
         * in the request must retain their previous values.
         */
        foreach ($fields as $field) {
            $name = $field['name'] ?? null;
            $type = $field['type'] ?? null;

            if (! is_string($name) || ! is_string($type)) {
                continue;
            }

            if (! array_key_exists($name, $submitted)) {
                continue;
            }

            $component = $this->fieldTypes->get($type);

            $normalized = $component->normalize(
                $submitted[$name],
                $field
            );

            if ($this->isEmptyValue($normalized)) {
                unset($metadata[$name]);
                continue;
            }

            $metadata[$name] = $normalized;
        }

        /*
         * Validate the merged result, not just submitted values.
         *
         * This ensures required fields are checked against both
         * existing values and newly submitted values when publishing.
         */
        $errors = [];

        foreach ($fields as $field) {
            $name = $field['name'] ?? null;
            $type = $field['type'] ?? null;

            if (! is_string($name) || ! is_string($type)) {
                continue;
            }

            $component = $this->fieldTypes->get($type);

            $validationField = $field;

            if (! $validateRequired) {
                // Disable only the top-level required constraint.
                // Repeater child requirements remain unchanged.
                $validationField['required'] = false;
            }

            if (array_key_exists($name, $metadata)) {
                $value = $metadata[$name];
            } else {
                $value = $this->emptyValidationValue($field);
            }

            $fieldErrors = $component->validate(
                $value,
                $validationField,
                $name
            );

            foreach ($fieldErrors as $error) {
                $errors[] = $error;
            }
        }

        return [
            'metadata' => $metadata,
            'errors' => $errors,
            'schema' => $schema,
        ];
    }

    /**
     * Render the form fields of a schema.
     *
     * @param list<array<string, mixed>> $fields
     * @param array<string, mixed>       $values
     */
    public function renderForm(array $fields, array $values = []): string
    {
        $html = '';

        foreach ($fields as $field) {
            $name = $field['name'] ?? null;
            $type = $field['type'] ?? null;

            if (! is_string($name) || ! is_string($type)) {
                continue;
            }

            $html .= $this->fieldTypes->get($type)->render(
                'metadata[' . $name . ']',
                $field,
                array_key_exists($name, $values)
                    ? $values[$name]
                    : ($field['default'] ?? null)
            );
        }

        return $html;
    }

    /**
     * Encode metadata as a JSON object.
     *
     * Casting to object ensures empty metadata is encoded as {}
     * rather than [].
     *
     * @param array<string, mixed> $metadata
     */
    public function encode(array $metadata): string
    {
        return json_encode(
            (object) $metadata,
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
    }

    /**
     * Decode stored metadata JSON into an associative array.
     *
     * Invalid JSON or a non-object root returns an empty array.
     *
     * @return array<string, mixed>
     */
    public function decode(?string $json): array
    {
        if ($json === null || trim($json) === '') {
            return [];
        }

        try {
            $metadata = json_decode(
                $json,
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException) {
            return [];
        }

        if (! is_array($metadata) || ! $this->isMetadataMap($metadata)) {
            return [];
        }

        return $metadata;
    }

    /**
     * Return an empty value compatible with the field type
     * when the metadata key is not present.
     *
     * @param array<string, mixed> $field
     */
    private function emptyValidationValue(array $field): mixed
    {
        if (
            ($field['type'] ?? null) === 'repeater'
            || ($field['multiple'] ?? false) === true
        ) {
            return [];
        }

        return null;
    }

    /**
     * Determine whether a normalized value should remove its key.
     */
    private function isEmptyValue(mixed $value): bool
    {
        return $value === null
            || $value === ''
            || $value === [];
    }

    /**
     * Ensure metadata is an associative map.
     *
     * An empty array is accepted as an empty metadata object.
     *
     * @param array<mixed> $metadata
     */
    private function isMetadataMap(array $metadata): bool
    {
        return $metadata === [] || ! array_is_list($metadata);
    }

    /**
     * Sanitize an existing metadata value into an associative map.
     *
     * @param array<mixed> $metadata
     * @return array<string, mixed>
     */
    private function sanitizeMetadata(array $metadata): array
    {
        if (! $this->isMetadataMap($metadata)) {
            return [];
        }

        $result = [];

        foreach ($metadata as $key => $value) {
            if (is_string($key)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }
}