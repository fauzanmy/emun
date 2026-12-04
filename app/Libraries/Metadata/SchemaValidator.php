<?php

declare(strict_types=1);

namespace App\Libraries\Metadata;

class SchemaValidator
{
    private const KEY_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';

    private const ROOT_KEYS = [
        'label',
        'description',
        'version',
        'active',
        'default_item_type',
        'fields',
    ];

    private const FIELD_KEYS = [
        'name',
        'label',
        'type',
        'description',
        'required',
        'options',
        'multiple',
        'default',
        'max_length',
        'min',
        'max',
        'max_items',
        'fields',
    ];

    private const FIELD_TYPES = [
        'text',
        'textarea',
        'number',
        'date',
        'select',
        'checkbox',
        'repeater',
    ];

    private const REPEATER_FIELD_TYPES = [
        'text',
        'textarea',
        'number',
        'date',
        'select',
        'checkbox',
    ];

    /**
     * Valid Item Types from Config\ItemTypes.
     *
     * @param array<string, string> $itemTypes
     */
    public function __construct(
        private readonly array $itemTypes = []
    ) {
    }

    /**
     * Validate a complete schema definition.
     *
     * @return list<string>
     */
    public function validate(array $schema): array
    {
        $errors = [];

        foreach (array_keys($schema) as $key) {
            if (! in_array($key, self::ROOT_KEYS, true)) {
                $errors[] = "Unknown schema property: {$key}.";
            }
        }

        if (
            ! isset($schema['label'])
            || ! is_string($schema['label'])
            || trim($schema['label']) === ''
        ) {
            $errors[] = 'Schema label is required.';
        }

        if (
            isset($schema['description'])
            && ! is_string($schema['description'])
        ) {
            $errors[] = 'Schema description must be a string.';
        }

        if (
            isset($schema['version'])
            && (! is_int($schema['version']) || $schema['version'] < 1)
        ) {
            $errors[] = 'Schema version must be an integer greater than zero.';
        }

        if (
            isset($schema['active'])
            && ! is_bool($schema['active'])
        ) {
            $errors[] = 'Schema active must be a boolean.';
        }

        if (array_key_exists('default_item_type', $schema)) {
            $itemType = $schema['default_item_type'];

            if (
                ! is_string($itemType)
                || ! array_key_exists($itemType, $this->itemTypes)
            ) {
                $errors[] = 'Schema default_item_type is not a valid Item Type.';
            }
        }

        if (
            ! isset($schema['fields'])
            || ! is_array($schema['fields'])
            || ! array_is_list($schema['fields'])
        ) {
            $errors[] = 'Schema fields must be a list.';
            return $errors;
        }

        if (count($schema['fields']) > 60) {
            $errors[] = 'Schema cannot contain more than 60 fields.';
        }

        $names = [];

        foreach ($schema['fields'] as $index => $field) {
            $path = "fields.{$index}";

            if (! is_array($field) || array_is_list($field)) {
                $errors[] = "{$path}: field definition must be an object.";
                continue;
            }

            $this->validateField($field, $path, $errors, $names);
        }

        return $errors;
    }

    /**
     * Validate one field definition.
     *
     * @param list<string> $errors
     * @param array<string, bool> $names
     */
    private function validateField(
        array $field,
        string $path,
        array &$errors,
        array &$names,
        bool $isRepeaterChild = false
    ): void {
        foreach (array_keys($field) as $key) {
            if (! in_array($key, self::FIELD_KEYS, true)) {
                $errors[] = "{$path}: unknown property '{$key}'.";
            }
        }

        $name = $field['name'] ?? null;

        if (
            ! is_string($name)
            || ! preg_match(self::KEY_PATTERN, $name)
        ) {
            $errors[] = "{$path}: invalid or missing field name.";
        } elseif (isset($names[$name])) {
            $errors[] = "{$path}: duplicate field name '{$name}'.";
        } else {
            $names[$name] = true;
        }

        if (
            ! isset($field['label'])
            || ! is_string($field['label'])
            || trim($field['label']) === ''
        ) {
            $errors[] = "{$path}: field label is required.";
        }

        if (
            isset($field['description'])
            && ! is_string($field['description'])
        ) {
            $errors[] = "{$path}: description must be a string.";
        }

        if (
            isset($field['required'])
            && ! is_bool($field['required'])
        ) {
            $errors[] = "{$path}: required must be a boolean.";
        }

        $type = $field['type'] ?? null;

        if (! is_string($type) || ! in_array($type, self::FIELD_TYPES, true)) {
            $errors[] = "{$path}: unsupported or missing field type.";
            return;
        }

        if (
            $isRepeaterChild
            && ! in_array($type, self::REPEATER_FIELD_TYPES, true)
        ) {
            $errors[] = "{$path}: unsupported repeater subfield type.";
            return;
        }

        if ($type === 'repeater') {
            $this->validateRepeater($field, $path, $errors);
            return;
        }

        if (array_key_exists('fields', $field)) {
            $errors[] = "{$path}: fields is only allowed for repeater.";
        }

        $this->validateMultiple($field, $type, $path, $errors);
        $this->validateOptions($field, $type, $path, $errors);
        $this->validateLimits($field, $type, $path, $errors);
        $this->validateDefault($field, $type, $path, $errors);
    }

    /**
     * Validate repeater definition and its child fields.
     *
     * @param list<string> $errors
     */
    private function validateRepeater(
        array $field,
        string $path,
        array &$errors
    ): void {
        if (array_key_exists('multiple', $field)) {
            $errors[] = "{$path}: multiple is not allowed for repeater.";
        }

        if (array_key_exists('options', $field)) {
            $errors[] = "{$path}: options is not allowed for repeater.";
        }

        if (array_key_exists('default', $field)) {
            $errors[] = "{$path}: default is not supported for repeater.";
        }

        $maxItems = $field['max_items'] ?? 50;

        if (
            ! is_int($maxItems)
            || $maxItems < 1
            || $maxItems > 50
        ) {
            $errors[] = "{$path}: max_items must be between 1 and 50.";
        }

        if (
            ! isset($field['fields'])
            || ! is_array($field['fields'])
            || ! array_is_list($field['fields'])
            || $field['fields'] === []
        ) {
            $errors[] = "{$path}: repeater must contain a non-empty fields list.";
            return;
        }

        $childNames = [];

        foreach ($field['fields'] as $index => $child) {
            $childPath = "{$path}.fields.{$index}";

            if (! is_array($child) || array_is_list($child)) {
                $errors[] = "{$childPath}: subfield definition must be an object.";
                continue;
            }

            $this->validateField(
                $child,
                $childPath,
                $errors,
                $childNames,
                true
            );
        }
    }

    /**
     * Validate multiple property.
     *
     * @param list<string> $errors
     */
    private function validateMultiple(
        array $field,
        string $type,
        string $path,
        array &$errors
    ): void {
        if (! array_key_exists('multiple', $field)) {
            return;
        }

        if (
            ! in_array($type, ['text', 'select'], true)
            || ! is_bool($field['multiple'])
        ) {
            $errors[] = "{$path}: multiple is only supported as a boolean for text and select.";
        }
    }

    /**
     * Validate select options.
     *
     * @param list<string> $errors
     */
    private function validateOptions(
        array $field,
        string $type,
        string $path,
        array &$errors
    ): void {
        if ($type !== 'select') {
            if (array_key_exists('options', $field)) {
                $errors[] = "{$path}: options is only allowed for select.";
            }

            return;
        }

        if (
            ! isset($field['options'])
            || ! is_array($field['options'])
            || ! array_is_list($field['options'])
            || $field['options'] === []
        ) {
            $errors[] = "{$path}: select requires a non-empty options list.";
            return;
        }

        if (count($field['options']) > 100) {
            $errors[] = "{$path}: select cannot have more than 100 options.";
        }

        $values = [];

        foreach ($field['options'] as $index => $option) {
            if (is_string($option)) {
                $value = $option;
            } elseif (
                is_array($option)
                && isset($option['value'], $option['label'])
                && is_string($option['value'])
                && is_string($option['label'])
                && trim($option['value']) !== ''
                && trim($option['label']) !== ''
                && count(array_diff(array_keys($option), ['value', 'label'])) === 0
            ) {
                $value = $option['value'];
            } else {
                $errors[] = "{$path}: invalid option at index {$index}.";
                continue;
            }

            if (isset($values[$value])) {
                $errors[] = "{$path}: duplicate option value '{$value}'.";
            }

            $values[$value] = true;
        }
    }

    /**
     * Validate field limits.
     *
     * @param list<string> $errors
     */
    private function validateLimits(
        array $field,
        string $type,
        string $path,
        array &$errors
    ): void {
        if (array_key_exists('max_length', $field)) {
            $max = $field['max_length'];

            $limit = $type === 'textarea' ? 10000 : 255;

            if (
                ! in_array($type, ['text', 'textarea'], true)
                || ! is_int($max)
                || $max < 1
                || $max > $limit
            ) {
                $errors[] = "{$path}: invalid max_length.";
            }
        }

        foreach (['min', 'max'] as $key) {
            if (
                array_key_exists($key, $field)
                && (
                    ! in_array($type, ['number'], true)
                    || ! is_int($field[$key]) && ! is_float($field[$key])
                )
            ) {
                $errors[] = "{$path}: {$key} is only valid as a number for number fields.";
            }
        }

        if (
            isset($field['min'], $field['max'])
            && is_numeric($field['min'])
            && is_numeric($field['max'])
            && $field['min'] > $field['max']
        ) {
            $errors[] = "{$path}: min cannot be greater than max.";
        }

        if (
            $type !== 'number'
            && (array_key_exists('min', $field) || array_key_exists('max', $field))
        ) {
            $errors[] = "{$path}: min and max are only allowed for number fields.";
        }

        if (array_key_exists('max_items', $field)) {
            $errors[] = "{$path}: max_items is only allowed for repeater.";
        }
    }

    /**
     * Validate default value against field type.
     *
     * @param list<string> $errors
     */
    private function validateDefault(
        array $field,
        string $type,
        string $path,
        array &$errors
    ): void {
        if (! array_key_exists('default', $field)) {
            return;
        }

        $value = $field['default'];
        $valid = false;

        switch ($type) {
            case 'text':
            case 'textarea':
            case 'date':
                $valid = is_string($value);
                break;

            case 'number':
                $valid = is_int($value) || is_float($value);
                break;

            case 'checkbox':
                $valid = is_bool($value);
                break;

            case 'select':
                $options = [];

                foreach ($field['options'] ?? [] as $option) {
                    $options[] = is_string($option)
                        ? $option
                        : ($option['value'] ?? null);
                }

                if (($field['multiple'] ?? false) === true) {
                    $valid = is_array($value)
                        && array_is_list($value)
                        && count(array_diff($value, $options)) === 0;
                } else {
                    $valid = is_string($value)
                        && in_array($value, $options, true);
                }
                break;
        }

        if (! $valid) {
            $errors[] = "{$path}: default value does not match field type or options.";
        }
    }
}
