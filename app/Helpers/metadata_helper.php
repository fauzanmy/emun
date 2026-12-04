<?php

declare(strict_types=1);

use App\Libraries\Metadata\Fields\FieldTypeRegistry;
use App\Libraries\Metadata\MetadataSchemaManager;
use App\Libraries\Metadata\MetadataService;

if (! function_exists('emun_metadata_context')) {
	/**
	 * Resolve metadata and schema for an item.
	 *
	 * Inactive schemas are supported. Unknown schemas fall back
	 * to General for display without changing the stored schema key.
	 *
	 * @return array{
	 *     metadata: array<string, mixed>,
	 *     fields: array<int, array<string, mixed>>
	 * }
	 */
	function emun_metadata_context(array $item): array
	{
		static $cache = [];

		$schemaKey = $item['metadata_schema'] ?? 'general';

		if (! is_string($schemaKey) || $schemaKey === '') {
			$schemaKey = 'general';
		}

		$metadataJson = is_string($item['metadata'] ?? null)
			? $item['metadata']
			: null;

		$cacheKey = hash(
			'sha256',
			$schemaKey . "\0" . ($metadataJson ?? '')
		);

		if (isset($cache[$cacheKey])) {
			return $cache[$cacheKey];
		}

		$schemaManager = new MetadataSchemaManager();

		$metadataService = new MetadataService(
			$schemaManager,
			new FieldTypeRegistry()
		);

		$schema = $metadataService->getSchema($schemaKey, true);

		// Unknown schema: use General only as a display fallback.
		if ($schema === null) {
			$schema = $metadataService->getSchema('general', true);
		}

		$cache[$cacheKey] = [
			'metadata' => $metadataService->decode($metadataJson),
			'fields' => is_array($schema['fields'] ?? null)
				? $schema['fields']
				: [],
		];

		return $cache[$cacheKey];
	}
}

if (! function_exists('item_metadata')) {
	/**
	 * Return metadata fields defined by the item's schema.
	 *
	 * @return list<array{
	 *     name: string,
	 *     label: string,
	 *     type: string,
	 *     value: mixed
	 * }>
	 */
	function item_metadata(array $item): array
	{
		$context = emun_metadata_context($item);
		$result = [];

		foreach ($context['fields'] as $field) {
			$name = $field['name'] ?? null;

			if (
				! is_string($name)
				|| ! array_key_exists($name, $context['metadata'])
			) {
				continue;
			}

			$result[] = [
				'name' => $name,
				'label' => (string) ($field['label'] ?? $name),
				'type' => (string) ($field['type'] ?? 'text'),
				'value' => $context['metadata'][$name],
			];
		}

		return $result;
	}
}

if (! function_exists('item_creators')) {
	/**
	 * Return creator names from the creators repeater.
	 *
	 * @return list<string>
	 */
	function item_creators(array $item): array
	{
		$context = emun_metadata_context($item);
		$creators = $context['metadata']['creators'] ?? [];

		if (! is_array($creators)) {
			return [];
		}

		$names = [];

		foreach ($creators as $creator) {
			if (! is_array($creator)) {
				continue;
			}

			$name = $creator['name'] ?? null;

			if (is_string($name) && trim($name) !== '') {
				$names[] = trim($name);
			}
		}

		return $names;
	}
}

if (! function_exists('item_metadata_other')) {
	/**
	 * Return metadata keys not defined by the item's display schema.
	 *
	 * @return array<string, mixed>
	 */
	function item_metadata_other(array $item): array
	{
		$context = emun_metadata_context($item);

		$knownKeys = [];

		foreach ($context['fields'] as $field) {
			$name = $field['name'] ?? null;

			if (is_string($name)) {
				$knownKeys[$name] = true;
			}
		}

		return array_diff_key(
			$context['metadata'],
			$knownKeys
		);
	}
}

if (! function_exists('metadata_value_html')) {
	/**
	 * Render metadata values safely, including arrays and repeater rows.
	 */
	function metadata_value_html(mixed $value): string
	{
		$render = static function (mixed $current) use (&$render): string {
			if ($current === null || $current === '') {
				return '<span>—</span>';
			}

			if (is_bool($current)) {
				return $current ? 'Yes' : 'No';
			}

			if (is_scalar($current)) {
				return esc((string) $current);
			}

			if (! is_array($current) || $current === []) {
				return '<span>—</span>';
			}

			// List of simple values, such as multiple subjects.
			if (array_is_list($current)) {
				$isScalarList = true;

				foreach ($current as $item) {
					if (! is_scalar($item) && $item !== null) {
						$isScalarList = false;
						break;
					}
				}

				if ($isScalarList) {
					$html = '<ul class="metadata-value-list">';

					foreach ($current as $item) {
						if ($item === null || $item === '') {
							continue;
						}

						$html .= '<li>' . $render($item) . '</li>';
					}

					return $html . '</ul>';
				}

				// Repeater rows, such as creators and contributors.
				$html = '<div class="metadata-repeater-list">';

				foreach ($current as $row) {
					if (! is_array($row) || $row === []) {
						continue;
					}

					$html .= '<dl class="metadata-repeater-row">';

					foreach ($row as $key => $item) {
						if ($item === null || $item === '') {
							continue;
						}

						$label = ucwords(
							str_replace(['_', '-'], ' ', (string) $key)
						);

						$html .= '<dt><strong>'
							. esc($label)
							. '</strong></dt>';

						$html .= '<dd>'
							. $render($item)
							. '</dd>';
					}

					$html .= '</dl>';
				}

				return $html . '</div>';
			}

			// Associative array.
			$html = '<dl class="metadata-value-details">';

			foreach ($current as $key => $item) {
				if ($item === null || $item === '') {
					continue;
				}

				$label = ucwords(
					str_replace(['_', '-'], ' ', (string) $key)
				);

				$html .= '<dt><strong>'
					. esc($label)
					. '</strong></dt>';

				$html .= '<dd>'
					. $render($item)
					. '</dd>';
			}

			return $html . '</dl>';
		};

		return $render($value);
	}
}