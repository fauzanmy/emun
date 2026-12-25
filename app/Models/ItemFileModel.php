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
	 * Thumbnail of one item for public pages: the newest public thumbnail
	 * row, or null. Authenticated and private thumbnails are never returned,
	 * so a public page cannot show them.
	 *
	 * @return array<string, mixed>|null
	 */
	public function findPublicThumbnail(int $itemId): ?array
	{
		return $this->findPublicThumbnails([$itemId])[$itemId] ?? null;
	}

	/**
	 * Public thumbnails of many items with one query.
	 *
	 * @param array<int, int|string> $itemIds
	 * @return array<int, array<string, mixed>> item id => row
	 */
	public function findPublicThumbnails(array $itemIds): array
	{
		$itemIds = array_values(array_unique(array_filter(
			array_map('intval', $itemIds),
			static fn (int $id): bool => $id > 0
		)));

		if ($itemIds === []) {
			return [];
		}

		$rows = $this->whereIn('item_id', $itemIds)
			->where('kind', 'thumbnail')
			->where('access', 'public')
			->orderBy('id', 'DESC')
			->findAll();

		$result = [];

		foreach ($rows as $row) {
			$itemId = (int) $row['item_id'];

			if (isset($result[$itemId])) {
				continue;
			}

			$metadata = self::decodeMetadata($row['metadata'] ?? null);

			// Rows still in the v0.7.4 shape are not renderable.
			if (\App\Libraries\Thumbnails\ThumbnailService::isThumbnailPath((string) $row['path']) && isset($metadata['variants'])) {
				$result[$itemId] = $row;
			}
		}

		return $result;
	}

	/**
	 * Driver-safe boolean read (MySQL returns 0/1, PostgreSQL t/f).
	 *
	 * @param array<string, mixed> $file
	 */
	public static function isPrimary(array $file): bool
	{
		return in_array($file['is_primary'] ?? false, [true, 1, '1', 't', 'true'], true);
	}

	/**
	 * Unmark every other primary original of the item, so that
	 * $keepFileId stays the only one.
	 */
	public function clearOtherPrimaryOriginals(int $itemId, int $keepFileId): bool
	{
		return $this->builder()
			->where('item_id', $itemId)
			->where('kind', 'original')
			->where('id !=', $keepFileId)
			->where('is_primary', true)
			->update(['is_primary' => false]) !== false;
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