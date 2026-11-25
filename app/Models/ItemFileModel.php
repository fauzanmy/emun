<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ItemFileModel extends Model
{
	/**
	 * File kinds that may be downloaded from the public site.
	 * Original and attachment files still use the PHP download endpoint.
	 */
	public const PUBLIC_KINDS = ['original', 'attachment'];

	protected $table = 'item_files';

	protected $primaryKey = 'id';

	protected $returnType = 'array';

	protected $allowedFields = [
		'item_id',
		'kind',
		'original_name',
		'stored_name',
		'is_primary',
		'disk',
		'path',
		'mime_type',
		'extension',
		'file_size',
		'checksum',
		'metadata',
	];

	protected $useTimestamps = false;

	/**
	 * Find the preferred thumbnail for one item.
	 *
	 * Priority:
	 * 1. Manual thumbnail
	 * 2. Generated thumbnail
	 * 3. Latest legacy thumbnail without source metadata
	 */
	public function findPreferredThumbnail(int $itemId): ?array
	{
		$files = $this->where('item_id', $itemId)
			->where('kind', 'thumbnail')
			->orderBy('id', 'DESC')
			->findAll();

		return $this->choosePreferredThumbnail($files);
	}

	/**
	 * Find preferred thumbnails for multiple items.
	 *
	 * @param array<int, int|string> $itemIds
	 * @return array<int, array<string, mixed>>
	 */
	public function findPreferredThumbnails(array $itemIds): array
	{
		$itemIds = array_values(array_unique(array_filter(
			array_map('intval', $itemIds),
			static fn (int $id): bool => $id > 0
		)));

		if ($itemIds === []) {
			return [];
		}

		$files = $this->whereIn('item_id', $itemIds)
			->where('kind', 'thumbnail')
			->orderBy('id', 'DESC')
			->findAll();

		$grouped = [];

		foreach ($files as $file) {
			$itemId = (int) $file['item_id'];
			$grouped[$itemId][] = $file;
		}

		$result = [];

		foreach ($grouped as $itemId => $itemFiles) {
			$thumbnail = $this->choosePreferredThumbnail($itemFiles);

			if ($thumbnail !== null) {
				$result[(int) $itemId] = $thumbnail;
			}
		}

		return $result;
	}

	/**
	 * @param array<int, array<string, mixed>> $files
	 */
	private function choosePreferredThumbnail(array $files): ?array
	{
		if ($files === []) {
			return null;
		}

		$legacyFallback = null;

		foreach ($files as $file) {
			$metadata = $this->decodeMetadata($file['metadata'] ?? null);

			if (($metadata['source'] ?? null) === 'manual') {
				return $file;
			}

			if (
				($metadata['source'] ?? null) === 'generated'
				&& $legacyFallback === null
			) {
				$legacyFallback = $file;
			}
		}

		if ($legacyFallback !== null) {
			return $legacyFallback;
		}

		// Compatibility fallback for records created before source metadata.
		return $files[0];
	}

	/**
	 * Build a stable key for a physical object identity.
	 */
	public static function objectKey(string $disk, string $path): string
	{
		return $disk . '|' . $path;
	}

	/**
	 * Find which physical objects are still referenced by any record.
	 *
	 * Identity is (disk, path). Uses idx_item_files_path_disk and
	 * runs one query per 100 objects instead of one per object.
	 *
	 * @param array<int, array{disk:string, path:string}> $objects
	 * @return array<string, true> Keys built by objectKey()
	 */
	public function findReferencedObjects(array $objects): array
	{
		$referenced = [];

		foreach (array_chunk($objects, 100) as $chunk) {
			$builder = $this->builder()
				->select('disk, path')
				->distinct();

			foreach ($chunk as $object) {
				$builder->orGroupStart()
					->where('path', $object['path'])
					->where('disk', $object['disk'])
					->groupEnd();
			}

			foreach ($builder->get()->getResultArray() as $row) {
				$referenced[self::objectKey(
					(string) $row['disk'],
					(string) $row['path']
				)] = true;
			}
		}

		return $referenced;
	}

	/**
	 * Decode file metadata safely.
	 *
	 * @return array<string, mixed>
	 */
	public static function decodeMetadata(mixed $metadata): array
	{
		if (is_array($metadata)) {
			return $metadata;
		}

		if (! is_string($metadata) || trim($metadata) === '') {
			return [];
		}

		$decoded = json_decode($metadata, true);

		return is_array($decoded) ? $decoded : [];
	}
}