<?php

declare(strict_types=1);

namespace App\Libraries\Items;

use App\Libraries\Metadata\MetadataSchemaManager;
use App\Libraries\Metadata\MetadataService;

/**
 * Chooses the metadata schema and renders one metadata form per schema
 * for the item create and edit pages.
 *
 * Only the selected schema's form is filled with values (old input, or
 * the item's stored metadata on edit); the other forms start empty so
 * the page can switch schemas client-side.
 */
final class ItemMetadataFormBuilder
{
	public function __construct(
		private MetadataSchemaManager $schemaManager,
		private MetadataService $metadata
	) {
	}

	/**
	 * Forms for a new item. Only active schemas are offered.
	 *
	 * The requested schema is used when it is active; otherwise "general",
	 * or the first active schema, or '' when there is none.
	 *
	 * @return array{
	 *     schemas: array<string, array<string, mixed>>,
	 *     metadataForms: array<string, string>,
	 *     selectedSchema: string
	 * }
	 */
	public function forCreate(mixed $requestedSchema): array
	{
		$schemas = $this->schemaManager->all(true);

		if (is_string($requestedSchema) && isset($schemas[$requestedSchema])) {
			$selectedSchema = $requestedSchema;
		} else {
			$selectedSchema = isset($schemas['general'])
				? 'general'
				: (string) (array_key_first($schemas) ?? '');
		}

		// Raw old input: the field components escape every value themselves.
		$values = old('metadata', [], false);

		return [
			'schemas'        => $schemas,
			'metadataForms'  => $this->renderForms($schemas, $selectedSchema, $values),
			'selectedSchema' => $selectedSchema,
		];
	}

	/**
	 * Forms for an existing item.
	 *
	 * A requested schema is used only when it is active; otherwise the
	 * item keeps its current schema, even an inactive one, which is then
	 * added to the active schemas offered. A schema key that no longer
	 * exists stays selected and is reported as unavailable instead of
	 * being replaced.
	 *
	 * @param array<string, mixed> $item
	 *
	 * @return array{
	 *     schemas: array<string, array<string, mixed>>,
	 *     metadataForms: array<string, string>,
	 *     selectedSchema: string,
	 *     schemaUnavailable: bool
	 * }
	 */
	public function forEdit(array $item, mixed $requestedSchema): array
	{
		$allSchemas    = $this->schemaManager->all(false);
		$activeSchemas = $this->schemaManager->all(true);

		$selectedSchema = is_string($requestedSchema) && isset($activeSchemas[$requestedSchema])
			? $requestedSchema
			: (string) ($item['metadata_schema'] ?? 'general');

		$schemas = $activeSchemas;

		if (isset($allSchemas[$selectedSchema])) {
			$schemas[$selectedSchema] = $allSchemas[$selectedSchema];
		}

		$stored = $this->metadata->decode($item['metadata'] ?? null);
		$values = old('metadata', $stored, false);

		return [
			'schemas'           => $schemas,
			'metadataForms'     => $this->renderForms($schemas, $selectedSchema, $values),
			'selectedSchema'    => $selectedSchema,
			'schemaUnavailable' => ! isset($allSchemas[$selectedSchema]),
		];
	}

	/**
	 * @param array<string, array<string, mixed>> $schemas
	 *
	 * @return array<string, string>
	 */
	private function renderForms(array $schemas, string $selectedSchema, mixed $values): array
	{
		$values = is_array($values) ? $values : [];
		$forms  = [];

		foreach ($schemas as $schemaKey => $schema) {
			$forms[$schemaKey] = $this->metadata->renderForm(
				$schema['fields'] ?? [],
				$schemaKey === $selectedSchema ? $values : []
			);
		}

		return $forms;
	}
}
