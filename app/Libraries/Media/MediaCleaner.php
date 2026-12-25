<?php

declare(strict_types=1);

namespace App\Libraries\Media;

use App\Libraries\Storage\StorageManager;
use App\Libraries\Thumbnails\ThumbnailService;
use App\Models\ItemFileModel;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Removes old storage objects listed in the manifests that emun:media-import
 * and emun:media-migrate write.
 *
 * An object is deleted only when
 * - no item_files row still refers to it (by path, or as a thumbnail variant),
 * - for a migration manifest, the copy on the target disk still has the size
 *   and SHA-256 recorded in the manifest.
 * Everything else is kept and reported. The command is safe to repeat.
 */
class MediaCleaner
{
	private StorageManager $storage;
	private ItemFileModel $files;

	public function __construct(?StorageManager $storage = null, ?ItemFileModel $files = null)
	{
		$this->storage = $storage ?? service('storage');
		$this->files   = $files ?? new ItemFileModel();
	}

	/**
	 * @param list<string> $manifests JSON-lines files
	 *
	 * @return array{
	 *     entries:int, deleted:int, would_delete:int, still_used:int, gone:int,
	 *     unverified:list<string>, failed:list<string>
	 * }
	 */
	public function run(array $manifests, bool $execute, ?callable $log = null): array
	{
		$result = ['entries' => 0, 'deleted' => 0, 'would_delete' => 0, 'still_used' => 0, 'gone' => 0, 'unverified' => [], 'failed' => []];
		$seen   = [];

		foreach ($manifests as $manifest) {
			if (! is_file($manifest) || ! is_readable($manifest)) {
				throw new InvalidArgumentException('Manifest not found: ' . $manifest);
			}

			foreach (file($manifest, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
				$entry = json_decode($line, true);
				$disk  = is_array($entry) ? (string) ($entry['from'] ?? $entry['disk'] ?? '') : '';
				$path  = is_array($entry) ? (string) ($entry['path'] ?? '') : '';

				if ($disk === '' || $path === '' || str_contains($path, '..')) {
					$result['failed'][] = basename($manifest) . ': invalid line';

					continue;
				}

				$key = $disk . '|' . $path;

				if (isset($seen[$key])) {
					continue;
				}

				$seen[$key] = true;
				$result['entries']++;

				try {
					$this->handle($entry, $disk, $path, $execute, $result, $log);
				} catch (Throwable $e) {
					$result['failed'][] = $key . ': ' . $e->getMessage();
				}
			}
		}

		return $result;
	}

	/**
	 * @param array<string, mixed> $entry
	 * @param array<string, mixed> $result
	 */
	private function handle(array $entry, string $disk, string $path, bool $execute, array &$result, ?callable $log): void
	{
		$source = $this->storage->disk($disk);

		if (! $source->exists($path)) {
			$result['gone']++;

			return;
		}

		if ($this->isReferenced($disk, $path)) {
			$result['still_used']++;
			$this->say($log, 'in use   ' . $disk . ' ' . $path);

			return;
		}

		// A migrated object may go only when its copy is still intact.
		if (isset($entry['to']) && is_string($entry['to'])) {
			if (! $this->copyIsIntact((string) $entry['to'], $path, (int) ($entry['size'] ?? 0), (string) ($entry['sha256'] ?? ''))) {
				$result['unverified'][] = $disk . ' ' . $path . ' (copy on "' . $entry['to'] . '" is missing or differs)';

				return;
			}
		}

		if (! $execute) {
			$result['would_delete']++;
			$this->say($log, 'to delete ' . $disk . ' ' . $path);

			return;
		}

		$source->delete($path);
		$result['deleted']++;
		$this->say($log, 'deleted  ' . $disk . ' ' . $path);
	}

	/**
	 * A row refers to an object by its path column or, for a thumbnail
	 * asset, by one of its variants. The disk of a row may be empty (default disk).
	 */
	private function isReferenced(string $disk, string $path): bool
	{
		$diskMatch = function ($builder) use ($disk): void {
			$builder->groupStart()->where('disk', $disk);

			if ($disk === $this->storage->defaultDiskName()) {
				$builder->orWhere('disk', '')->orWhere('disk IS NULL', null, false);
			}

			$builder->groupEnd();
		};

		$builder = $this->files->builder()->where('path', $path);
		$diskMatch($builder);

		if ($builder->countAllResults() > 0) {
			return true;
		}

		// Thumbnail variants live in metadata. Prefilter by file name, then decode.
		// The cast is needed because PostgreSQL has no LIKE for JSON columns.
		$name     = basename($path);
		$castType = $this->files->db->DBDriver === 'Postgre' ? 'TEXT' : 'CHAR';
		$builder  = $this->files->builder()
			->select('metadata')
			->where('kind', ThumbnailService::KIND)
			->where('CAST(metadata AS ' . $castType . ') LIKE', '%' . $name . '%');
		$diskMatch($builder);

		foreach ($builder->get()->getResultArray() as $row) {
			$paths = ThumbnailService::objectPaths(ItemFileModel::decodeMetadata($row['metadata'] ?? null));

			if (in_array($path, $paths, true)) {
				return true;
			}
		}

		return false;
	}

	private function copyIsIntact(string $diskName, string $path, int $size, string $sha256): bool
	{
		if ($sha256 === '') {
			return false;
		}

		$disk = $this->storage->disk($diskName);

		if (! $disk->exists($path) || ($size > 0 && $disk->fileSize($path) !== $size)) {
			return false;
		}

		$stream = $disk->readStream($path);

		if (! is_resource($stream)) {
			throw new RuntimeException('Unable to read ' . $path . ' on ' . $diskName . '.');
		}

		try {
			$context = hash_init('sha256');
			hash_update_stream($context, $stream);
		} finally {
			fclose($stream);
		}

		return hash_equals($sha256, hash_final($context));
	}

	private function say(?callable $log, string $line): void
	{
		if ($log !== null) {
			$log($line);
		}
	}
}
