<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\ItemTypes;

/**
 * Resolves item types and metadata schemas, and collects validated
 * metadata fields for a schema. Independent of the HTTP request.
 */
class ItemMetadataService
{
	public const MAX_VALUE_LENGTH = 2000;

	private ItemTypes $config;

	public function __construct(?ItemTypes $config = null)
	{
		$this->config = $config ?? config(ItemTypes::class);
	}

	/**
	 * Resolve an item type (kind of object), falling back when unknown.
	 */
	public function resolveType(mixed $type, string $fallback = 'document'): string
	{
		$types = $this->config->types;

		if (is_string($type) && array_key_exists($type, $types)) {
			return $type;
		}

		return array_key_exists($fallback, $types) ? $fallback : 'document';
	}

	/**
	 * Resolve a metadata schema, falling back when unknown.
	 */
	public function resolveSchema(mixed $schema, string $fallback = 'general'): string
	{
		$schemas = $this->config->schemaLabels;

		if (is_string($schema) && array_key_exists($schema, $schemas)) {
			return $schema;
		}

		return array_key_exists($fallback, $schemas) ? $fallback : 'general';
	}

	/**
	 * Collect validated metadata fields for the selected schema.
	 *
	 * Unknown fields, non-string values, empty values, and values longer
	 * than MAX_VALUE_LENGTH are skipped.
	 *
	 * @return array<string, string>
	 */
	public function collect(mixed $submitted, string $schema): array
	{
		if (! is_array($submitted)) {
			return [];
		}

		$fields   = $this->config->schemas[$schema] ?? [];
		$metadata = [];

		foreach ($fields as $field) {
			$value = $submitted[$field] ?? null;

			if (! is_string($value)) {
				continue;
			}

			$value = trim($value);

			if ($value === '' || mb_strlen($value) > self::MAX_VALUE_LENGTH) {
				continue;
			}

			$metadata[$field] = $value;
		}

		return $metadata;
	}
}