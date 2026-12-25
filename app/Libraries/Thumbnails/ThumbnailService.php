<?php

declare(strict_types=1);

namespace App\Libraries\Thumbnails;

use App\Libraries\Files\MimeDetector;
use App\Libraries\Storage\StorageInterface;
use App\Libraries\Storage\StorageManager;
use App\Models\ItemFileModel;
use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Thumbnail assets without a dedicated table.
 *
 * An asset is one representative `path` (thumbnails/Y/m/...) used by one or
 * more item_files rows with kind=thumbnail. Everything that describes the
 * asset lives in item_files.metadata, identically on every row of the path:
 *
 *   source          manual | generated
 *   owner_id        user that owns the asset
 *   source_file_id  original item_files.id for generated assets, else null
 *   variants        name => {path, width, height, size}; includes `path`
 *
 * Visibility is item_files.access. Usage is the number of rows sharing the
 * path. Because a change touches every row of a path, all changes go through
 * this service. Reuse inserts one row and never copies a file. Files always
 * live on the default disk; item_files.disk is not used to locate them.
 */
class ThumbnailService
{
	public const KIND = 'thumbnail';

	public const SOURCE_MANUAL    = 'manual';
	public const SOURCE_GENERATED = 'generated';

	public const ACCESS_PUBLIC        = 'public';
	public const ACCESS_AUTHENTICATED = 'authenticated';
	public const ACCESS_PRIVATE       = 'private';

	private const SOURCES = [self::SOURCE_MANUAL, self::SOURCE_GENERATED];

	/** From the most open to the strictest. */
	private const ACCESS_LEVELS = [
		self::ACCESS_PUBLIC,
		self::ACCESS_AUTHENTICATED,
		self::ACCESS_PRIVATE,
	];

	private const PATH_PREFIX = 'thumbnails/';

	/** GIF is excluded so that animated images are never flattened. */
	private const IMAGE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

	private StorageManager $storage;
	private ItemFileModel $files;
	private BaseConnection $db;
	private ?ThumbnailVariantService $variants;

	public function __construct(
		?StorageManager $storage = null,
		?ItemFileModel $files = null,
		?ThumbnailVariantService $variants = null
	) {
		$this->storage  = $storage ?? service('storage');
		$this->files    = $files ?? new ItemFileModel();
		$this->db       = $this->files->db;
		$this->variants = $variants;
	}

	// ------------------------------------------------------------------
	// Metadata shape
	// ------------------------------------------------------------------

	/**
	 * Build and validate the metadata shared by every row of an asset.
	 *
	 * @param array<string, array{path:string, width:int, height:int, size:int}> $variants
	 * @return array<string, mixed>
	 */
	public static function buildMetadata(
		string $source,
		int $ownerId,
		array $variants,
		?int $sourceFileId = null
	): array {
		$metadata = [
			'source'         => $source,
			'owner_id'       => $ownerId,
			'source_file_id' => $sourceFileId,
			'variants'       => $variants,
		];

		self::assertMetadata($metadata);

		return $metadata;
	}

	/**
	 * @param array<string, mixed> $metadata
	 * @throws InvalidArgumentException when the shape is not valid
	 */
	public static function assertMetadata(array $metadata): void
	{
		if (! in_array($metadata['source'] ?? null, self::SOURCES, true)) {
			throw new InvalidArgumentException('Thumbnail source must be manual or generated.');
		}

		if (! is_int($metadata['owner_id'] ?? null) || $metadata['owner_id'] < 1) {
			throw new InvalidArgumentException('Thumbnail owner_id is required.');
		}

		$sourceFileId = $metadata['source_file_id'] ?? null;
		if ($sourceFileId !== null && (! is_int($sourceFileId) || $sourceFileId < 1)) {
			throw new InvalidArgumentException('Thumbnail source_file_id must be a positive integer or null.');
		}

		$variants = $metadata['variants'] ?? null;
		if (! is_array($variants) || $variants === []) {
			throw new InvalidArgumentException('Thumbnail variants are required.');
		}

		$seen = [];
		foreach ($variants as $name => $variant) {
			if (! is_string($name) || $name === '' || ! is_array($variant)) {
				throw new InvalidArgumentException('Invalid thumbnail variant.');
			}

			$path = $variant['path'] ?? null;
			if (! is_string($path) || ! self::isThumbnailPath($path)) {
				throw new InvalidArgumentException('Thumbnail variant path must be under thumbnails/.');
			}

			if (isset($seen[$path])) {
				throw new InvalidArgumentException('Thumbnail variant paths must be unique.');
			}
			$seen[$path] = true;

			foreach (['width', 'height', 'size'] as $key) {
				if (! is_int($variant[$key] ?? null) || $variant[$key] < 1) {
					throw new InvalidArgumentException('Thumbnail variant ' . $key . ' must be a positive integer.');
				}
			}
		}
	}

	/**
	 * Every object of an asset: the paths of all its variants.
	 *
	 * @param array<string, mixed> $metadata
	 * @return list<string>
	 */
	public static function objectPaths(array $metadata): array
	{
		$paths = [];

		foreach (($metadata['variants'] ?? []) as $variant) {
			if (is_array($variant) && is_string($variant['path'] ?? null)) {
				$paths[] = $variant['path'];
			}
		}

		return array_values(array_unique($paths));
	}

	public static function isThumbnailPath(string $path): bool
	{
		return str_starts_with($path, self::PATH_PREFIX)
			&& ! str_contains($path, '..')
			&& ! str_contains($path, '\\')
			&& ! str_ends_with($path, '/');
	}

	// ------------------------------------------------------------------
	// Reading
	// ------------------------------------------------------------------

	/**
	 * All rows that use the asset.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function rows(string $path): array
	{
		return $this->files
			->where('kind', self::KIND)
			->where('path', $path)
			->orderBy('id', 'ASC')
			->findAll();
	}

	/**
	 * Number of rows that use the asset, whatever the state of their items.
	 */
	public function usageCount(string $path): int
	{
		return $this->files
			->where('kind', self::KIND)
			->where('path', $path)
			->countAllResults();
	}

	// ------------------------------------------------------------------
	// Writing
	// ------------------------------------------------------------------

	/**
	 * Register a new asset for an item after its files are written.
	 *
	 * The row describes the representative variant; `path` must be one of
	 * the variants in metadata. Nothing is written to storage here.
	 *
	 * @param array<string, mixed> $metadata From buildMetadata()
	 * @param array{
	 *     path:string, original_name:string, mime_type:string,
	 *     extension:string, file_size:int, checksum:string
	 * } $row
	 */
	public function register(
		int $itemId,
		array $row,
		array $metadata,
		string $access = self::ACCESS_PRIVATE
	): int {
		self::assertMetadata($metadata);
		$this->assertAccess($access);

		if (! in_array($row['path'], self::objectPaths($metadata), true)) {
			throw new InvalidArgumentException('Row path must be one of the thumbnail variants.');
		}

		return $this->insertRow($itemId, [
			'original_name' => $row['original_name'],
			'stored_name'   => basename($row['path']),
			'access'        => $access,
			'path'          => $row['path'],
			'mime_type'     => $row['mime_type'],
			'extension'     => $row['extension'],
			'file_size'     => $row['file_size'],
			'checksum'      => $row['checksum'],
		], $metadata);
	}

	/**
	 * Use an existing asset for another item.
	 *
	 * Inserts one row with the same path, access and metadata. No variant is
	 * generated and no file is copied. Repeating the call returns the
	 * existing row.
	 */
	public function reuse(int $itemId, int $sourceFileId): int
	{
		$source = $this->files->find($sourceFileId);

		if ($source === null || ($source['kind'] ?? '') !== self::KIND) {
			throw new RuntimeException('Thumbnail asset not found.');
		}

		$existing = $this->files
			->where('item_id', $itemId)
			->where('kind', self::KIND)
			->where('path', $source['path'])
			->first();

		if ($existing !== null) {
			return (int) $existing['id'];
		}

		$metadata = ItemFileModel::decodeMetadata($source['metadata'] ?? null);
		self::assertMetadata($metadata);

		return $this->insertRow($itemId, [
			'original_name' => $source['original_name'],
			'stored_name'   => $source['stored_name'],
			'access'        => $source['access'],
			'path'          => $source['path'],
			'mime_type'     => $source['mime_type'],
			'extension'     => $source['extension'],
			'file_size'     => $source['file_size'],
			'checksum'      => $source['checksum'],
		], $metadata);
	}

	// ------------------------------------------------------------------
	// Creating assets
	// ------------------------------------------------------------------

	/**
	 * Manual thumbnail: build one variant set from an uploaded image and
	 * make it the item's thumbnail, replacing the previous one.
	 *
	 * The uploaded file itself is not kept; the largest variant is the
	 * representative of the asset. A failure leaves the previous thumbnail
	 * untouched and writes nothing.
	 *
	 * @return int item_files id of the new row
	 */
	public function createFromUpload(
		int $itemId,
		string $localPath,
		string $originalName,
		int $ownerId,
		string $access = self::ACCESS_PUBLIC
	): int {
		$this->assertAccess($access);

		if (! in_array(MimeDetector::detect($localPath), self::IMAGE_MIME_TYPES, true)) {
			throw new RuntimeException('Thumbnails must be JPEG, PNG, or WebP.');
		}

		$generated = $this->variants()->generateFromFile($localPath, $access);
		$fileId    = $this->persist($itemId, $generated, $originalName, self::SOURCE_MANUAL, $ownerId, null, $access);

		$this->releaseOthers($itemId, $fileId);

		return $fileId;
	}

	/**
	 * Automatic thumbnail from the primary image original of an item.
	 *
	 * The asset inherits the access of its source file. Nothing happens when
	 * the original is not a primary JPEG/PNG/WebP, or when the item has a
	 * manual thumbnail (a manual thumbnail always wins). Repeating the call
	 * for the same original returns the existing row. A generated thumbnail
	 * of an earlier original is replaced.
	 *
	 * @return int|null item_files id, or null when no thumbnail applies
	 */
	public function createFromOriginal(int $itemId, int $originalFileId, int $ownerId): ?int
	{
		$original = $this->files->find($originalFileId);

		if (
			$original === null
			|| (int) $original['item_id'] !== $itemId
			|| ($original['kind'] ?? '') !== 'original'
			|| ! ItemFileModel::isPrimary($original)
			|| ! in_array((string) $original['mime_type'], self::IMAGE_MIME_TYPES, true)
		) {
			return null;
		}

		$generatedRows = [];

		foreach ($this->itemRows($itemId) as $row) {
			$metadata = ItemFileModel::decodeMetadata($row['metadata'] ?? null);

			if (($metadata['source'] ?? null) === self::SOURCE_MANUAL) {
				return null;
			}

			if ((int) ($metadata['source_file_id'] ?? 0) === $originalFileId) {
				return (int) $row['id'];
			}

			$generatedRows[] = $row;
		}

		$access = in_array($original['access'], self::ACCESS_LEVELS, true)
			? (string) $original['access']
			: self::ACCESS_PRIVATE;

		$generated = $this->variants()->generateFromStorage(
			(string) $original['path'],
			$original['disk'] !== '' ? (string) $original['disk'] : null,
			$access
		);

		$fileId = $this->persist(
			$itemId,
			$generated,
			(string) $original['original_name'],
			self::SOURCE_GENERATED,
			$ownerId,
			$originalFileId,
			$access
		);

		$this->releaseOthers($itemId, $fileId);

		return $fileId;
	}

	/**
	 * Use an existing asset as the item's thumbnail, replacing the previous
	 * one. No file is generated or copied.
	 *
	 * @return int item_files id of the row now used by the item
	 */
	public function replaceWithAsset(int $itemId, int $sourceFileId): int
	{
		$fileId = $this->reuse($itemId, $sourceFileId);

		$this->releaseOthers($itemId, $fileId);

		return $fileId;
	}

	/**
	 * Remove the item's thumbnail. The files are deleted only when no other
	 * item uses the asset.
	 */
	public function removeFromItem(int $itemId): void
	{
		$this->releaseOthers($itemId, 0);
	}

	/**
	 * Thumbnail rows of one item, newest first.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function itemRows(int $itemId): array
	{
		return $this->files
			->where('item_id', $itemId)
			->where('kind', self::KIND)
			->orderBy('id', 'DESC')
			->findAll();
	}

	/**
	 * @param array{variants: array<string, array<string, int|string>>, representative: array<string, int|string>} $generated
	 */
	private function persist(
		int $itemId,
		array $generated,
		string $originalName,
		string $source,
		int $ownerId,
		?int $sourceFileId,
		string $access
	): int {
		$representative = $generated['representative'];

		try {
			$metadata = self::buildMetadata($source, $ownerId, $generated['variants'], $sourceFileId);

			return $this->register($itemId, [
				'path'          => (string) $representative['path'],
				'original_name' => $originalName,
				'mime_type'     => (string) $representative['mime_type'],
				'extension'     => (string) $representative['extension'],
				'file_size'     => (int) $representative['file_size'],
				'checksum'      => (string) $representative['checksum'],
			], $metadata, $access);
		} catch (Throwable $e) {
			$this->variants()->delete(self::objectPaths(['variants' => $generated['variants']]));

			throw $e;
		}
	}

	/**
	 * Detach every thumbnail row of the item except $keepFileId.
	 */
	private function releaseOthers(int $itemId, int $keepFileId): void
	{
		foreach ($this->itemRows($itemId) as $row) {
			if ((int) $row['id'] !== $keepFileId) {
				$this->release((int) $row['id']);
			}
		}
	}

	private function variants(): ThumbnailVariantService
	{
		return $this->variants ??= new ThumbnailVariantService($this->storage);
	}

	/**
	 * Merge values into the metadata of every row of the asset.
	 *
	 * Shared keys only (source, owner_id, source_file_id, variants); the
	 * result must remain valid.
	 *
	 * @param array<string, mixed> $patch
	 */
	public function updateMetadata(string $path, array $patch): void
	{
		$rows = $this->rows($path);

		if ($rows === []) {
			throw new RuntimeException('Thumbnail asset not found.');
		}

		$metadata = array_replace(
			ItemFileModel::decodeMetadata($rows[0]['metadata'] ?? null),
			array_intersect_key($patch, array_flip(['source', 'owner_id', 'source_file_id', 'variants']))
		);

		self::assertMetadata($metadata);

		$this->db->table('item_files')
			->where('kind', self::KIND)
			->where('path', $path)
			->update(['metadata' => json_encode($metadata, JSON_UNESCAPED_SLASHES)]);
	}

	/**
	 * Change the visibility of the asset: every object moves to the right
	 * storage area, then every row gets the new access value.
	 *
	 * If anything fails, objects already moved are moved back and the rows
	 * stay as they were.
	 */
	public function setAccess(string $path, string $access): void
	{
		$this->assertAccess($access);

		$rows = $this->rows($path);

		if ($rows === []) {
			throw new RuntimeException('Thumbnail asset not found.');
		}

		$metadata = ItemFileModel::decodeMetadata($rows[0]['metadata'] ?? null);
		self::assertMetadata($metadata);

		$disk     = $this->storage->disk();
		$previous = (string) $rows[0]['access'];
		$moved    = [];

		try {
			foreach (self::objectPaths($metadata) as $objectPath) {
				$disk->setVisibility($objectPath, $access);
				$moved[] = $objectPath;
			}

			$this->db->table('item_files')
				->where('kind', self::KIND)
				->where('path', $path)
				->update(['access' => $access]);
		} catch (Throwable $e) {
			$this->moveBack($disk, $moved, $previous);

			throw new RuntimeException('Unable to change thumbnail visibility.', 0, $e);
		}
	}

	/**
	 * An original became stricter: every asset generated from it that is
	 * more open gets the same access, also where other items reuse it.
	 *
	 * Manual assets are never touched, and nothing is ever made more open.
	 *
	 * @throws RuntimeException when an asset cannot be changed
	 */
	public function tightenGenerated(int $originalFileId, string $access): void
	{
		$this->assertAccess($access);

		$sourceFileId = $this->db->DBDriver === 'Postgre'
			? "metadata::jsonb ->> 'source_file_id'"
			: "JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.source_file_id'))";

		$rows = $this->files
			->where('kind', self::KIND)
			->where($sourceFileId . ' = ' . $this->db->escape((string) $originalFileId), null, false)
			->findAll();

		$paths = [];

		foreach ($rows as $row) {
			$metadata = ItemFileModel::decodeMetadata($row['metadata'] ?? null);

			if (
				($metadata['source'] ?? null) === self::SOURCE_GENERATED
				&& self::isStricter($access, (string) $row['access'])
			) {
				$paths[(string) $row['path']] = true;
			}
		}

		foreach (array_keys($paths) as $path) {
			$this->setAccess((string) $path, $access);
		}
	}

	/**
	 * Whether $access is stricter than $current. An unknown current value
	 * already counts as private.
	 */
	public static function isStricter(string $access, string $current): bool
	{
		$strictest = count(self::ACCESS_LEVELS) - 1;
		$rank      = static function (string $level) use ($strictest): int {
			$position = array_search($level, self::ACCESS_LEVELS, true);

			return $position === false ? $strictest : $position;
		};

		return $rank($access) > $rank($current);
	}

	/**
	 * Detach one row from its item.
	 *
	 * The asset's files are deleted only when no other row uses the path.
	 *
	 * @return bool true when the files were deleted
	 */
	public function release(int $fileId): bool
	{
		$row = $this->files->find($fileId);

		if ($row === null || ($row['kind'] ?? '') !== self::KIND) {
			return false;
		}

		$this->files->delete($fileId);

		if ($this->usageCount((string) $row['path']) > 0) {
			return false;
		}

		$this->deleteObjects(ItemFileModel::decodeMetadata($row['metadata'] ?? null), (string) $row['path']);

		return true;
	}

	/**
	 * After rows were removed (for example when an item is purged), delete
	 * the files of every asset that no row uses any more.
	 *
	 * @param list<array<string, mixed>> $removedRows Rows as they were before deletion
	 */
	public function releaseUnused(array $removedRows): void
	{
		$seen = [];

		foreach ($removedRows as $row) {
			$path = (string) ($row['path'] ?? '');

			if ($path === '' || isset($seen[$path]) || ($row['kind'] ?? '') !== self::KIND) {
				continue;
			}

			$seen[$path] = true;

			if ($this->usageCount($path) === 0) {
				$this->deleteObjects(ItemFileModel::decodeMetadata($row['metadata'] ?? null), $path);
			}
		}
	}

	/**
	 * Delete an asset everywhere: every row and every file.
	 *
	 * Originals and attachments are never touched.
	 *
	 * @return list<int> Item ids that used the asset
	 */
	public function deleteAsset(string $path): array
	{
		$rows = $this->rows($path);

		if ($rows === []) {
			return [];
		}

		$this->db->table('item_files')
			->where('kind', self::KIND)
			->where('path', $path)
			->delete();

		$this->deleteObjects(ItemFileModel::decodeMetadata($rows[0]['metadata'] ?? null), $path);

		return array_map(static fn (array $row): int => (int) $row['item_id'], $rows);
	}

	// ------------------------------------------------------------------
	// Internals
	// ------------------------------------------------------------------

	/**
	 * @param array<string, mixed> $fields
	 * @param array<string, mixed> $metadata
	 */
	private function insertRow(int $itemId, array $fields, array $metadata): int
	{
		$id = $this->files->insert($fields + [
			'item_id'    => $itemId,
			'kind'       => self::KIND,
			'is_primary' => false,
			'disk'       => $this->storage->defaultDiskName(),
			'metadata'   => json_encode($metadata, JSON_UNESCAPED_SLASHES),
			'created_at' => date('Y-m-d H:i:s'),
		]);

		if ($id === false || $id === 0) {
			throw new RuntimeException('Unable to save thumbnail record.');
		}

		return (int) $id;
	}

	/**
	 * Delete the files of an asset. Missing files are ignored; failures are
	 * logged and left for the cleanup command, never raised, because the
	 * database no longer refers to them.
	 *
	 * @param array<string, mixed> $metadata
	 */
	private function deleteObjects(array $metadata, string $fallbackPath): void
	{
		$paths = self::objectPaths($metadata);

		if ($paths === []) {
			$paths = [$fallbackPath];
		}

		$disk = $this->storage->disk();

		foreach ($paths as $objectPath) {
			if (! self::isThumbnailPath($objectPath)) {
				continue;
			}

			try {
				$disk->delete($objectPath);
			} catch (Throwable $e) {
				log_message('error', 'Unable to delete thumbnail object {path}: {message}', [
					'path'    => $objectPath,
					'message' => $e->getMessage(),
				]);
			}
		}
	}

	/**
	 * @param list<string> $paths
	 */
	private function moveBack(StorageInterface $disk, array $paths, string $access): void
	{
		foreach ($paths as $objectPath) {
			try {
				$disk->setVisibility($objectPath, $access);
			} catch (Throwable $e) {
				log_message('error', 'Unable to restore thumbnail visibility of {path}: {message}', [
					'path'    => $objectPath,
					'message' => $e->getMessage(),
				]);
			}
		}
	}

	private function assertAccess(string $access): void
	{
		if (! in_array($access, self::ACCESS_LEVELS, true)) {
			throw new InvalidArgumentException('Invalid thumbnail access level: ' . $access);
		}
	}
}
