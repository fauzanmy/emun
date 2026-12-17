<?php

declare(strict_types=1);

namespace App\Libraries\Media;

use App\Libraries\Storage\StorageInterface;
use App\Libraries\Storage\StorageManager;
use App\Libraries\Thumbnails\ThumbnailService;
use App\Models\ItemFileModel;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Copies every stored object of one disk to another and, on request, points
 * the database at the new disk.
 *
 * - Safe to repeat: an object that is already on the target with the same
 *   SHA-256 is left alone, so an interrupted run simply continues.
 * - Every copy is read back from the target and compared (size + SHA-256).
 *   The source checksum is also compared with item_files.checksum when the
 *   database has one.
 * - Nothing is ever deleted from the source. Listing the verified objects in a
 *   manifest lets the cleanup (step 11) remove them later.
 * - item_files.disk of a row is changed only when every object of that row is
 *   verified on the target, and only when asked for ($switch). Paths never
 *   change, so no URL or path rewriting is needed.
 * - Works both ways (local -> s3 and s3 -> local), because it only uses the
 *   storage interface. Thumbnail objects keep their visibility area (public
 *   or protected) through the access of their rows.
 */
class MediaMigrator
{
	private const BATCH = 500;

	private StorageManager $storage;
	private ItemFileModel $files;

	public function __construct(?StorageManager $storage = null, ?ItemFileModel $files = null)
	{
		$this->storage = $storage ?? service('storage');
		$this->files   = $files ?? new ItemFileModel();
	}

	/**
	 * Every object referenced by a row of the source disk, keyed by path.
	 *
	 * @return array<string, array{path:string, thumbnail:bool, access:string, checksum:string, size:?int, rows:list<int>}>
	 */
	public function objects(string $from): array
	{
		$objects = [];
		$lastId  = 0;

		do {
			$builder = $this->files->builder()->where('id >', $lastId)->orderBy('id', 'ASC')->limit(self::BATCH);

			$builder->groupStart()->where('disk', $from);

			if ($from === $this->storage->defaultDiskName()) {
				$builder->orWhere('disk', '')->orWhere('disk IS NULL', null, false);
			}

			$builder->groupEnd();

			$rows = $builder->get()->getResultArray();

			foreach ($rows as $row) {
				$lastId = (int) $row['id'];

				foreach ($this->pathsOf($row) as $path => $known) {
					$thumbnail = ($row['kind'] ?? '') === ThumbnailService::KIND;

					$objects[$path] ??= [
						'path'      => $path,
						'thumbnail' => $thumbnail,
						'access'    => (string) $row['access'],
						'checksum'  => $known ? (string) ($row['checksum'] ?? '') : '',
						'size'      => $known && (int) ($row['file_size'] ?? 0) > 0 ? (int) $row['file_size'] : null,
						'rows'      => [],
					];

					$objects[$path]['rows'][] = $lastId;
				}
			}
		} while (count($rows) === self::BATCH);

		return $objects;
	}

	/**
	 * @param string|null $manifest JSON-lines file listing every verified object
	 * @param callable|null $log fn(string $line): void, called for each object
	 *
	 * @return array{
	 *     objects:int, copied:int, present:int, would_copy:int, missing:list<string>,
	 *     failed:list<string>, bytes:int, rows_switched:int, rows_to_switch:int
	 * }
	 */
	public function run(
		string $from,
		string $to,
		bool $execute,
		bool $switch = false,
		?string $manifest = null,
		?callable $log = null
	): array {
		if ($from === '' || $to === '' || $from === $to) {
			throw new InvalidArgumentException('Give two different disks (from and to).');
		}

		// Both disks must be usable before anything is touched.
		$source = $this->storage->disk($from);
		$target = $this->storage->disk($to);

		$result = [
			'objects' => 0, 'copied' => 0, 'present' => 0, 'would_copy' => 0,
			'missing' => [], 'failed' => [], 'bytes' => 0, 'rows_switched' => 0, 'rows_to_switch' => 0,
		];

		$objects  = $this->objects($from);
		$verified = [];
		$badRows  = [];

		$result['objects'] = count($objects);

		foreach ($objects as $path => $object) {
			try {
				$state = $this->migrateObject($source, $target, $object, $execute);
			} catch (Throwable $e) {
				$result['failed'][] = $path . ': ' . $e->getMessage();
				$badRows            = array_merge($badRows, $object['rows']);
				$this->say($log, 'failed   ' . $path);

				continue;
			}

			if ($state['status'] === 'missing') {
				$result['missing'][] = $path;
				$badRows             = array_merge($badRows, $object['rows']);
				$this->say($log, 'missing  ' . $path);

				continue;
			}

			if ($state['status'] === 'would-copy') {
				$result['would_copy']++;
				$badRows = array_merge($badRows, $object['rows']);
				$this->say($log, 'to copy  ' . $path);

				continue;
			}

			$result[$state['status'] === 'copied' ? 'copied' : 'present']++;
			$result['bytes'] += $state['size'];
			$verified[$path]  = $state + ['path' => $path];
			$this->say($log, str_pad($state['status'], 8) . ' ' . $path);
		}

		if ($execute) {
			$this->writeManifest($manifest, $from, $to, $verified);
		}

		// A row can move only when all of its objects are verified on the target.
		$rowIds = [];

		foreach ($objects as $object) {
			foreach ($object['rows'] as $id) {
				$rowIds[$id] = true;
			}
		}

		$movable = array_values(array_diff(array_keys($rowIds), array_unique($badRows)));

		$result['rows_to_switch'] = count($movable);

		if ($execute && $switch && $movable !== []) {
			foreach (array_chunk($movable, 200) as $chunk) {
				$this->files->builder()->whereIn('id', $chunk)->update(['disk' => $to]);
			}

			$result['rows_switched'] = count($movable);
		}

		return $result;
	}

	/**
	 * @param array<string, mixed> $object
	 * @return array{status:string, size:int, checksum:string}
	 */
	private function migrateObject(StorageInterface $source, StorageInterface $target, array $object, bool $execute): array
	{
		$path = $object['path'];

		if (! $source->exists($path)) {
			return ['status' => 'missing', 'size' => 0, 'checksum' => ''];
		}

		if (! $execute) {
			return [
				'status'   => $this->sameSize($target, $path, $object['size'] ?? $source->fileSize($path)) ? 'present' : 'would-copy',
				'size'     => $source->fileSize($path),
				'checksum' => '',
			];
		}

		$temp = fopen('php://temp/maxmemory:16777216', 'w+b');
		$in   = $source->readStream($path);

		if ($temp === false || ! is_resource($in)) {
			throw new RuntimeException('Unable to read the source object.');
		}

		try {
			stream_copy_to_stream($in, $temp);
		} finally {
			fclose($in);
		}

		try {
			$size = (int) ftell($temp);
			rewind($temp);
			$checksum = $this->hashStream($temp);

			if ($object['checksum'] !== '' && ! hash_equals($object['checksum'], $checksum)) {
				throw new RuntimeException('Checksum differs from the database; the source object is not copied.');
			}

			if ($object['size'] !== null && $object['size'] !== $size) {
				throw new RuntimeException('Size differs from the database; the source object is not copied.');
			}

			if ($this->targetMatches($target, $path, $size, $checksum)) {
				return ['status' => 'present', 'size' => $size, 'checksum' => $checksum];
			}

			rewind($temp);
			$target->writeStream($path, $temp, ['visibility' => $this->visibilityOf($object)]);
		} finally {
			fclose($temp);
		}

		if (! $this->targetMatches($target, $path, $size, $checksum)) {
			throw new RuntimeException('The copy could not be verified (size or SHA-256 differs).');
		}

		return ['status' => 'copied', 'size' => $size, 'checksum' => $checksum];
	}

	/** Public thumbnails go to the public area; everything else stays private. */
	private function visibilityOf(array $object): string
	{
		return $object['thumbnail'] && $object['access'] === ThumbnailService::ACCESS_PUBLIC ? 'public' : 'private';
	}

	private function sameSize(StorageInterface $target, string $path, int $size): bool
	{
		try {
			return $target->exists($path) && $target->fileSize($path) === $size;
		} catch (Throwable) {
			return false;
		}
	}

	private function targetMatches(StorageInterface $target, string $path, int $size, string $checksum): bool
	{
		try {
			if (! $target->exists($path) || $target->fileSize($path) !== $size) {
				return false;
			}

			$back = $target->readStream($path);

			if (! is_resource($back)) {
				return false;
			}

			try {
				return hash_equals($checksum, $this->hashStream($back));
			} finally {
				fclose($back);
			}
		} catch (Throwable) {
			return false;
		}
	}

	/** @param resource $stream */
	private function hashStream($stream): string
	{
		$context = hash_init('sha256');
		hash_update_stream($context, $stream);

		return hash_final($context);
	}

	/**
	 * Object paths of a row. The value tells whether the row's own size and
	 * checksum describe that object (they do for the file path only).
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, bool>
	 */
	private function pathsOf(array $row): array
	{
		$paths = [];

		if (($row['kind'] ?? '') === ThumbnailService::KIND) {
			foreach (ThumbnailService::objectPaths(ItemFileModel::decodeMetadata($row['metadata'] ?? null)) as $path) {
				$paths[$path] = false;
			}
		}

		if ((string) ($row['path'] ?? '') !== '') {
			$paths[(string) $row['path']] = true;
		}

		return $paths;
	}

	/**
	 * @param array<string, array{status:string, size:int, checksum:string, path:string}> $verified
	 */
	private function writeManifest(?string $manifest, string $from, string $to, array $verified): void
	{
		if ($manifest === null || $verified === []) {
			return;
		}

		if (! is_dir(dirname($manifest)) && ! mkdir(dirname($manifest), 0750, true) && ! is_dir(dirname($manifest))) {
			throw new RuntimeException('Unable to create the manifest directory.');
		}

		$lines = '';

		foreach ($verified as $object) {
			$lines .= json_encode([
				'from'   => $from,
				'to'     => $to,
				'path'   => $object['path'],
				'size'   => $object['size'],
				'sha256' => $object['checksum'],
			], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
		}

		if (file_put_contents($manifest, $lines, FILE_APPEND | LOCK_EX) === false) {
			throw new RuntimeException('Unable to write the manifest.');
		}
	}

	private function say(?callable $log, string $line): void
	{
		if ($log !== null) {
			$log($line);
		}
	}
}
