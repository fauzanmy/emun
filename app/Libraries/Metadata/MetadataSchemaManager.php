<?php

declare(strict_types=1);

namespace App\Libraries\Metadata;

/**
 * Loads and manages file-based metadata schemas.
 *
 * Built-in schemas have priority over custom schemas.
 * Schema files are read-only from the application's perspective.
 */
class MetadataSchemaManager
{
	private const MAX_FILE_SIZE = 65536;

	private const KEY_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';

	private string $builtInPath;

	private string $customPath;

	private SchemaValidator $validator;

	/**
	 * Loaded schema definitions, indexed by schema key.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $schemas = [];

	/**
	 * Schema loading warnings.
	 *
	 * @var list<array{file: string, message: string}>
	 */
	private array $warnings = [];

	private bool $loaded = false;

	public function __construct(
		?string $builtInPath = null,
		?string $customPath = null,
		?SchemaValidator $validator = null
	) {
		$this->builtInPath = $builtInPath ?? APPPATH . 'Schemas';

		if ($customPath !== null) {
			$this->customPath = $this->resolvePath($customPath);
		} else {
			$configuredPath = function_exists('env')
				? env('SCHEMAS_PATH', WRITEPATH . 'schemas')
				: WRITEPATH . 'schemas';

			$this->customPath = $this->resolvePath((string) $configuredPath);
		}

		if ($validator !== null) {
			$this->validator = $validator;
		} else {
			$itemTypes = [];

			if (function_exists('config')) {
				$itemTypeConfig = config('ItemTypes');
				$itemTypes = $itemTypeConfig->types ?? [];
			}

			$this->validator = new SchemaValidator($itemTypes);
		}
	}

	/**
	 * Return all available schemas.
	 *
	 * Inactive schemas are included by default so existing items
	 * can still resolve their schema definition.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function all(bool $activeOnly = false): array
	{
		$this->load();

		if (! $activeOnly) {
			return $this->schemas;
		}

		return array_filter(
			$this->schemas,
			static fn (array $schema): bool =>
				$schema['active'] === true
		);
	}

	/**
	 * Find a schema by its filename-derived key.
	 *
	 * Returns inactive schemas as well.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get(string $key): ?array
	{
		$this->load();

		return $this->schemas[$key] ?? null;
	}

	/**
	 * Find an active schema.
	 *
	 * @return array<string, mixed>|null
	 */
	public function getActive(string $key): ?array
	{
		$schema = $this->get($key);

		if ($schema === null || $schema['active'] !== true) {
			return null;
		}

		return $schema;
	}

	/**
	 * Check whether a schema exists.
	 */
	public function has(string $key): bool
	{
		return $this->get($key) !== null;
	}

	/**
	 * Check whether a schema exists and is active.
	 */
	public function isActive(string $key): bool
	{
		return $this->getActive($key) !== null;
	}

	/**
	 * Return schema loading warnings.
	 *
	 * @return list<array{file: string, message: string}>
	 */
	public function warnings(): array
	{
		$this->load();

		return $this->warnings;
	}

	/**
	 * Return configured schema directories.
	 *
	 * @return array{built_in: string, custom: string}
	 */
	public function paths(): array
	{
		return [
			'built_in' => $this->builtInPath,
			'custom'   => $this->customPath,
		];
	}

	/**
	 * Clear the in-memory cache and reload schemas on next access.
	 */
	public function reload(): void
	{
		$this->schemas = [];
		$this->warnings = [];
		$this->loaded = false;
	}

	/**
	 * Load built-in and custom schemas once per manager instance.
	 */
	private function load(): void
	{
		if ($this->loaded) {
			return;
		}

		$this->schemas = [];
		$this->warnings = [];

		// Built-in schemas are loaded first and take priority.
		$this->loadDirectory($this->builtInPath, 'built-in');

		// Custom schemas cannot override built-in schema keys.
		$this->loadDirectory($this->customPath, 'custom');

		$this->loaded = true;
	}

	/**
	 * Read JSON schema files from a directory.
	 */
	private function loadDirectory(
		string $directory,
		string $source
	): void {
		if (! is_dir($directory)) {
			if ($source === 'built-in') {
				$this->addWarning(
					$directory,
					'Built-in schema directory does not exist.'
				);
			}

			return;
		}

		$files = glob(
			rtrim($directory, DIRECTORY_SEPARATOR)
				. DIRECTORY_SEPARATOR
				. '*.json'
		);

		if ($files === false) {
			$this->addWarning(
				$directory,
				'Unable to read schema directory.'
			);

			return;
		}

		sort($files, SORT_STRING);

		foreach ($files as $file) {
			$key = basename($file, '.json');

			if (! preg_match(self::KEY_PATTERN, $key)) {
				$this->addWarning(
					$file,
					'Invalid schema filename. Expected lowercase letters, numbers, and underscores.'
				);

				continue;
			}

			if (! is_file($file) || ! is_readable($file)) {
				$this->addWarning(
					$file,
					'Schema file is not a readable regular file.'
				);

				continue;
			}

			$fileSize = filesize($file);

			if ($fileSize === false || $fileSize > self::MAX_FILE_SIZE) {
				$this->addWarning(
					$file,
					'Schema file exceeds the 64 KB size limit.'
				);

				continue;
			}

			$contents = file_get_contents($file);

			if ($contents === false) {
				$this->addWarning(
					$file,
					'Unable to read schema file.'
				);

				continue;
			}

			try {
				$definition = json_decode(
					$contents,
					true,
					512,
					JSON_THROW_ON_ERROR
				);
			} catch (\JsonException $e) {
				$this->addWarning(
					$file,
					'Invalid JSON: ' . $e->getMessage()
				);

				continue;
			}

			if (! is_array($definition) || array_is_list($definition)) {
				$this->addWarning($file, 'Schema root must be a JSON object.');

				continue;
			}

			$validationErrors = $this->validator->validate($definition);

			if ($validationErrors !== []) {
				$this->addWarning(
					$file,
					'Invalid schema: ' . implode(' ', $validationErrors)
				);

				continue;
			}

			if (
				! isset($definition['label'])
				|| ! is_string($definition['label'])
				|| trim($definition['label']) === ''
			) {
				$this->addWarning(
					$file,
					'Schema must have a non-empty label.'
				);

				continue;
			}

			if (
				! isset($definition['fields'])
				|| ! is_array($definition['fields'])
				|| ! array_is_list($definition['fields'])
			) {
				$this->addWarning(
					$file,
					'Schema fields must be a JSON array.'
				);

				continue;
			}

			if (
				isset($this->schemas[$key])
				&& $source === 'custom'
			) {
				$this->addWarning(
					$file,
					'Custom schema conflicts with a built-in schema. Built-in schema takes priority.'
				);

				log_message(
					'warning',
					'Custom metadata schema "{key}" ignored because a built-in schema has the same key.',
					['key' => $key]
				);

				continue;
			}

			$definition['key'] = $key;
			$definition['source'] = $source;
			$definition['path'] = $file;

			$definition['version'] = isset($definition['version'])
				&& is_int($definition['version'])
				&& $definition['version'] > 0
					? $definition['version']
					: 1;

			$definition['active'] = $definition['active'] ?? true;

			if (! is_bool($definition['active'])) {
				$this->addWarning(
					$file,
					'Schema active property must be a boolean.'
				);

				continue;
			}

			$this->schemas[$key] = $definition;
		}
	}

	/**
	 * Record a warning and write it to the application log.
	 */
	private function addWarning(
		string $file,
		string $message
	): void {
		$this->warnings[] = [
			'file'    => $file,
			'message' => $message,
		];

		log_message(
			'warning',
			'Metadata schema warning in "{file}": {message}',
			[
				'file'    => $file,
				'message' => $message,
			]
		);
	}

	/**
	 * Resolve a configured custom schema path.
	 *
	 * Relative paths are resolved from the project root.
	 */
	private function resolvePath(string $path): string
	{
		$path = trim($path);

		if ($path === '') {
			return WRITEPATH . 'schemas';
		}

		if (
			str_starts_with($path, DIRECTORY_SEPARATOR)
			|| preg_match('/^[A-Za-z]:[\\\\\/]/', $path)
		) {
			return rtrim($path, DIRECTORY_SEPARATOR);
		}

		return rtrim(ROOTPATH . $path, DIRECTORY_SEPARATOR);
	}
}