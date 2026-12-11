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
		'access',
		'disk',
		'path',
		'mime_type',
		'extension',
		'file_size',
		'checksum',
		'metadata',
		'created_at',
	];

	protected $useTimestamps = false;

	/**
	 * Find the preferred thumbnail for one item.
	 *
	 * Priority:
	 * 1. Generated Small variant
	 * 2. Manual thumbnail source
	 */
	public function findPreferredThumbnail(int $itemId): ?array
	{
		$files = $this->where('item_id', $itemId)
			->where('kind', 'thumbnail')
			->orderBy('id', 'DESC')
			->findAll();

		$preferred = $this->choosePreferredThumbnail($files);
		if ($preferred !== null) {
			$preferred['variants'] = $this->chooseThumbnailVariants($files);
		}
		return $preferred;
	}

	/**
	 * Find the responsive thumbnail variants for one item.
	 * The returned map is keyed by small, medium, and large.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function findThumbnailVariants(int $itemId): array
	{
		$files = $this->where('item_id', $itemId)
			->where('kind', 'thumbnail')
			->orderBy('id', 'DESC')
			->findAll();

		return $this->chooseThumbnailVariants($files);
	}

	/**
	 * Resolve the best private preview source for a dashboard item.
	 * Manual thumbnails take priority, followed by original image files,
	 * then the largest generated thumbnail for legacy records.
	 *
	 * @return array<string, mixed>|null
	 */
	public function findPreviewSource(int $itemId): ?array
	{
		$thumbnails = $this->where('item_id', $itemId)
			->where('kind', 'thumbnail')
			->orderBy('id', 'DESC')
			->findAll();

		foreach ($thumbnails as $file) {
			$metadata = self::decodeMetadata($file['metadata'] ?? null);
			if (($metadata['source'] ?? null) === 'manual') {
				return $file;
			}
		}

		$original = $this->where('item_id', $itemId)
			->where('kind', 'original')
			->whereIn('mime_type', ['image/jpeg', 'image/png', 'image/webp'])
			->orderBy('is_primary', 'DESC')
			->orderBy('id', 'DESC')
			->first();

		if ($original !== null) {
			return $original;
		}

		$variants = $this->chooseThumbnailVariants($thumbnails);
		foreach (['large', 'medium', 'small'] as $variant) {
			if (isset($variants[$variant])) {
				return $variants[$variant];
			}
		}

		return null;
	}

	/**
	 * Whether this physical thumbnail object is referenced by at least one
	 * non-deleted published item in a public collection.
	 */
	public function hasPublicThumbnailReference(string $disk, string $path): bool
	{
		return $this->db->table('item_files')
			->join('items', 'items.id = item_files.item_id')
			->join('collections', 'collections.id = items.collection_id')
			->where('item_files.kind', 'thumbnail')
			->where('item_files.disk', $disk)
			->where('item_files.path', $path)
			->where('items.status', 'published')
			->where('items.deleted_at', null)
			->where('collections.visibility', 'public')
			->where('collections.deleted_at', null)
			->countAllResults() > 0;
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
				$thumbnail['variants'] = $this->chooseThumbnailVariants($itemFiles);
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

		$variants = $this->chooseThumbnailVariants($files);
		foreach (['small', 'medium', 'large'] as $size) {
			if (isset($variants[$size])) {
				return $variants[$size];
			}
		}

		// Manual source remains a valid fallback when generated variants are disabled/unavailable.
		foreach ($files as $file) {
			$metadata = self::decodeMetadata($file['metadata'] ?? null);
			if (($metadata['source'] ?? null) === 'manual') {
				return $file;
			}
		}

		return null;
	}

	/**
	 * @param array<int, array<string, mixed>> $files
	 * @return array<string, array<string, mixed>>
	 */
	private function chooseThumbnailVariants(array $files): array
	{
		$variants = [];
		$manual = null;

		foreach ($files as $file) {
			$metadata = self::decodeMetadata($file['metadata'] ?? null);
			$source = $metadata['source'] ?? null;
			$variant = $metadata['variant'] ?? null;

			if ($source === 'manual' && $manual === null) {
				$manual = $file;
			}

			if ($source === 'generated' && in_array($variant, ['small', 'medium', 'large'], true) && ! isset($variants[$variant])) {
				$variants[$variant] = $file;
			}
		}

		// Generated variants disabled in settings are not active/public variants.
		$settings = (new \App\Libraries\ImageProcessingSettings())->all();
		foreach ($variants as $name => $file) {
			$metadata = self::decodeMetadata($file['metadata'] ?? null);
			if (($metadata['source'] ?? null) === 'generated' && empty($settings['variants'][$name]['enabled'])) {
				unset($variants[$name]);
			}
		}

		// A manual source is the fallback for the primary thumbnail only.
		if ($manual !== null && ! isset($variants['small'])) {
			$variants['small'] = $manual;
		}

		return $variants;
	}

	/**
	 * Restrict the query to manually uploaded thumbnails.
	 *
	 * metadata is a JSON column, so the filter is driver-specific.
	 */
	public function manualThumbnailsOnly(): static
	{
		$this->where('item_files.kind', 'thumbnail');

		$expression = $this->db->DBDriver === 'Postgre'
			? "item_files.metadata::jsonb ->> 'source' = 'manual'"
			: "JSON_UNQUOTE(JSON_EXTRACT(item_files.metadata, '$.source')) = 'manual'";

		return $this->where($expression, null, false);
	}

	/**
	 * Count the active items that use each physical object.
	 *
	 * Uses idx_item_files_path_disk and one query per 100 objects.
	 *
	 * @param array<int, array{disk:string, path:string}> $objects
	 * @return array<string, int> Keys built by objectKey()
	 */
	public function countObjectReferences(array $objects): array
	{
		$counts = [];

		foreach (array_chunk($objects, 100) as $chunk) {
			$builder = $this->builder()
				->select(
					'item_files.disk, item_files.path, '
					. 'COUNT(DISTINCT item_files.item_id) AS total',
					false
				)
				->join('items', 'items.id = item_files.item_id')
				->where('items.deleted_at', null)
				->groupStart();

			foreach ($chunk as $object) {
				$builder->orGroupStart()
					->where('item_files.path', $object['path'])
					->where('item_files.disk', $object['disk'])
					->groupEnd();
			}

			$builder
				->groupEnd()
				->groupBy('item_files.disk, item_files.path');

			foreach ($builder->get()->getResultArray() as $row) {
				$counts[self::objectKey(
					(string) $row['disk'],
					(string) $row['path']
				)] = (int) $row['total'];
			}
		}

		return $counts;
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