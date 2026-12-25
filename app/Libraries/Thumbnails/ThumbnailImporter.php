<?php

declare(strict_types=1);

namespace App\Libraries\Thumbnails;

use App\Libraries\Storage\StorageInterface;
use App\Libraries\Storage\StorageManager;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use RuntimeException;
use Throwable;

/**
 * Converts the thumbnails of Emun v0.7.4 to thumbnail assets.
 *
 * v0.7.4 stored a thumbnail as separate rows per variant (small, medium,
 * large) under `<category>/Y/m/thumbnails/`, plus the uploaded master of a
 * manual cover as its own thumbnail row, and duplicated whole sets when a
 * master was reused. The new model is one asset per set: one row per item
 * pointing at the largest variant under `thumbnails/Y/m/`.
 *
 * Rules:
 *  - Original files are never read for writing, moved, or deleted.
 *  - Old thumbnail objects are copied, verified (size and checksum), and
 *    only then are the old rows replaced in one transaction. Old objects
 *    are never deleted here; they are listed in a manifest for the cleanup.
 *  - Items sharing one manual master share one asset.
 *  - A source without variants gets a freshly generated set. A source that
 *    is missing from storage is reported and its rows are left untouched.
 *  - Image items without any thumbnail row get one from their primary
 *    original.
 *  - Running again changes nothing: migrated rows are recognised by their
 *    `thumbnails/` path and `variants` metadata.
 */
class ThumbnailImporter
{
	private const VARIANTS = ['large', 'medium', 'small'];

	private StorageManager $storage;
	private ThumbnailService $thumbnails;
	private ThumbnailVariantService $variants;
	private ItemFileModel $files;
	private ItemModel $items;

	public function __construct(
		?StorageManager $storage = null,
		?ThumbnailService $thumbnails = null,
		?ThumbnailVariantService $variants = null,
		?ItemFileModel $files = null
	) {
		$this->storage    = $storage ?? service('storage');
		$this->thumbnails = $thumbnails ?? new ThumbnailService($this->storage);
		$this->variants   = $variants ?? new ThumbnailVariantService($this->storage);
		$this->files      = $files ?? new ItemFileModel();
		$this->items      = new ItemModel();
	}

	// ------------------------------------------------------------------
	// Planning (read only)
	// ------------------------------------------------------------------

	/**
	 * @return array{groups: list<array<string, mixed>>, already_migrated: int}
	 */
	public function plan(?int $onlyItemId = null): array
	{
		$query = $this->files->where('kind', ThumbnailService::KIND)->orderBy('item_id', 'ASC')->orderBy('id', 'ASC');

		if ($onlyItemId !== null) {
			$query->where('item_id', $onlyItemId);
		}

		$byItem   = [];
		$migrated = 0;

		foreach ($query->findAll() as $row) {
			$metadata = ItemFileModel::decodeMetadata($row['metadata'] ?? null);

			if (ThumbnailService::isThumbnailPath((string) $row['path']) && isset($metadata['variants'])) {
				$migrated++;
				continue;
			}

			$row['_meta']                     = $metadata;
			$byItem[(int) $row['item_id']][] = $row;
		}

		$units = [];

		foreach ($byItem as $itemId => $rows) {
			$units[] = $this->unitFor($itemId, $rows);
		}

		$groups = $this->mergeUnits($units);

		foreach ($this->imageItemsWithoutThumbnail($onlyItemId) as $group) {
			$groups[] = $group;
		}

		foreach ($groups as &$group) {
			$this->inspect($group);
		}
		unset($group);

		return ['groups' => $groups, 'already_migrated' => $migrated];
	}

	/**
	 * @param list<array<string, mixed>> $rows Old thumbnail rows of one item
	 * @return array<string, mixed>
	 */
	private function unitFor(int $itemId, array $rows): array
	{
		$manual    = null;
		$generated = [];

		foreach ($rows as $row) {
			$meta = $row['_meta'];

			if (isset($meta['variant']) && in_array($meta['variant'], ['small', 'medium', 'large'], true)) {
				$generated[(int) ($meta['source_file_id'] ?? 0)][(string) $meta['variant']] = $row; // later ids win
			} elseif ($manual === null || (int) $row['id'] > (int) $manual['id']) {
				$manual = $row;
			}
		}

		$set = [];
		if ($manual !== null && isset($generated[(int) $manual['id']])) {
			$set = $generated[(int) $manual['id']];
		} elseif ($manual === null && $generated !== []) {
			uasort($generated, static fn (array $a, array $b): int => max(array_column($b, 'id')) <=> max(array_column($a, 'id')));
			$set = reset($generated);
		}

		$sample = $set !== [] ? reset($set) : $manual;

		return [
			'item_id'        => $itemId,
			'manual'         => $manual,
			'set'            => $set,
			'source_file_id' => $manual === null ? (int) ($sample['_meta']['source_file_id'] ?? 0) : 0,
			'access'         => in_array($sample['access'] ?? '', ['public', 'authenticated', 'private'], true) ? (string) $sample['access'] : 'public',
			'old_rows'       => $rows,
		];
	}

	/**
	 * Items that share one manual master share one asset.
	 *
	 * @param list<array<string, mixed>> $units
	 * @return list<array<string, mixed>>
	 */
	private function mergeUnits(array $units): array
	{
		$groups = [];

		foreach ($units as $unit) {
			$key = $unit['manual'] !== null
				? 'manual|' . $unit['manual']['disk'] . '|' . $unit['manual']['path']
				: 'item|' . $unit['item_id'];

			if (! isset($groups[$key])) {
				$groups[$key] = [
					'key'            => $key,
					'source'         => $unit['manual'] !== null ? ThumbnailService::SOURCE_MANUAL : ThumbnailService::SOURCE_GENERATED,
					'source_file_id' => $unit['source_file_id'] > 0 ? $unit['source_file_id'] : null,
					'access'         => $unit['access'],
					'item_ids'       => [],
					'master'         => $unit['manual'],
					'set'            => [],
					'old_rows'       => [],
					'issues'         => [],
					'notes'          => [],
				];
			}

			$group                     = &$groups[$key];
			$group['item_ids'][]       = $unit['item_id'];
			$group['old_rows']         = array_merge($group['old_rows'], $unit['old_rows']);

			if ($group['set'] === [] && $unit['set'] !== []) {
				$group['set']    = $unit['set'];
				$group['access'] = $unit['access'];
			}
			unset($group);
		}

		return array_values($groups);
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function imageItemsWithoutThumbnail(?int $onlyItemId): array
	{
		$query = $this->items->withDeleted()->where('item_type', 'image');

		if ($onlyItemId !== null) {
			$query->where('id', $onlyItemId);
		}

		$groups = [];

		foreach ($query->findAll() as $item) {
			$itemId = (int) $item['id'];

			if ($this->thumbnails->itemRows($itemId) !== []) {
				continue;
			}

			$original = $this->files
				->where('item_id', $itemId)
				->where('kind', 'original')
				->where('is_primary', true)
				->whereIn('mime_type', ['image/jpeg', 'image/png', 'image/webp'])
				->orderBy('id', 'DESC')
				->first();

			if ($original === null) {
				continue;
			}

			$groups[] = [
				'key'            => 'create|' . $itemId,
				'source'         => ThumbnailService::SOURCE_GENERATED,
				'source_file_id' => (int) $original['id'],
				'access'         => in_array($original['access'], ['public', 'authenticated', 'private'], true) ? (string) $original['access'] : 'private',
				'item_ids'       => [$itemId],
				'master'         => $original,
				'set'            => [],
				'old_rows'       => [],
				'issues'         => [],
				'notes'          => [],
				'create'         => true,
			];
		}

		return $groups;
	}

	/**
	 * Fill `mode`, `owner_id`, `issues` and `notes`. Reads storage, never writes.
	 *
	 * @param array<string, mixed> $group
	 */
	private function inspect(array &$group): void
	{
		$first = (int) $group['item_ids'][0];
		$item  = $this->items->withDeleted()->find($first);

		$group['owner_id'] = (int) ($item['owner_id'] ?? $item['created_by'] ?? 0);

		if ($group['owner_id'] < 1) {
			$group['issues'][] = 'Item #' . $first . ' has no owner.';
		}

		if ($group['set'] !== []) {
			$group['mode'] = 'move';

			foreach ($group['set'] as $name => $row) {
				$problem = $this->objectProblem((string) ($row['disk'] ?: $this->storage->defaultDiskName()), (string) $row['path'], (int) $row['file_size']);

				if ($problem !== null) {
					$group['issues'][] = ucfirst((string) $name) . ' variant: ' . $problem;
				}
			}
		} else {
			$group['mode'] = 'generate';
			$master        = $group['master'];

			if ($master === null) {
				$group['issues'][] = 'No source image to generate from.';
			} else {
				$problem = $this->objectProblem((string) ($master['disk'] ?: $this->storage->defaultDiskName()), (string) $master['path'], null);

				if ($problem !== null) {
					$group['issues'][] = 'Source image: ' . $problem;
				}
			}
		}

		if (($group['create'] ?? false) !== true && count($group['item_ids']) > 1) {
			$group['notes'][] = 'Shared by ' . count($group['item_ids']) . ' items: one asset, reused.';
		}

		if ($group['access'] === 'public' && $group['source'] === ThumbnailService::SOURCE_GENERATED && $group['source_file_id'] !== null) {
			$original = $this->files->find((int) $group['source_file_id']);

			if ($original !== null && ($original['access'] ?? 'public') !== 'public') {
				$group['notes'][] = 'Public thumbnail of a ' . $original['access'] . ' original (as in v0.7.4).';
			}
		}
	}

	private function objectProblem(string $diskName, string $path, ?int $size): ?string
	{
		try {
			$disk = $this->storage->disk($diskName);

			if (! $disk->exists($path)) {
				return 'missing in storage (' . $diskName . ':' . $path . ')';
			}

			if ($size !== null && $size > 0 && $disk->fileSize($path) !== $size) {
				return 'size differs from the database (' . $path . ')';
			}
		} catch (Throwable $e) {
			return 'cannot be checked: ' . $e->getMessage();
		}

		return null;
	}

	// ------------------------------------------------------------------
	// Running
	// ------------------------------------------------------------------

	/**
	 * @param string|null $manifest Path of the JSON-lines file listing the old objects
	 * @return array{
	 *     groups:int, migrated:int, generated:int, failed:int, skipped:int,
	 *     already_migrated:int, assets:int, errors:list<string>
	 * }
	 */
	public function run(bool $execute, ?string $manifest = null, ?int $onlyItemId = null, ?callable $log = null): array
	{
		$plan   = $this->plan($onlyItemId);
		$report = [
			'groups'           => count($plan['groups']),
			'migrated'         => 0,
			'generated'        => 0,
			'failed'           => 0,
			'skipped'          => 0,
			'already_migrated' => $plan['already_migrated'],
			'assets'           => 0,
			'errors'           => [],
		];

		foreach ($plan['groups'] as $group) {
			if ($group['issues'] !== []) {
				$report['failed']++;
				$report['errors'][] = $this->label($group) . ': ' . implode(' ', $group['issues']);
				continue;
			}

			if (! $execute) {
				$report['skipped']++;
				continue;
			}

			try {
				$this->apply($group, $manifest);

				$report['assets']++;
				$report[$group['mode'] === 'move' ? 'migrated' : 'generated']++;

				if ($log !== null) {
					$log($this->label($group) . ' done');
				}
			} catch (Throwable $e) {
				$report['failed']++;
				$report['errors'][] = $this->label($group) . ': ' . $e->getMessage();
			}
		}

		return $report;
	}

	/**
	 * @param array<string, mixed> $group
	 */
	public function label(array $group): string
	{
		return 'Item ' . implode(',', array_map(static fn (int $id): string => '#' . $id, $group['item_ids']))
			. ' [' . $group['mode'] . ', ' . $group['source'] . ']';
	}

	/**
	 * @param array<string, mixed> $group
	 */
	private function apply(array $group, ?string $manifest): void
	{
		$access  = (string) $group['access'];
		$written = [];

		try {
			if ($group['mode'] === 'move') {
				$generated = $this->copySet($group['set'], $access, $written);
			} else {
				$master    = $group['master'];
				$generated = $this->variants->generateFromStorage(
					(string) $master['path'],
					(string) ($master['disk'] ?: $this->storage->defaultDiskName()),
					$access
				);
				$written   = ThumbnailService::objectPaths(['variants' => $generated['variants']]);
			}

			$metadata = ThumbnailService::buildMetadata(
				(string) $group['source'],
				(int) $group['owner_id'],
				$generated['variants'],
				$group['source'] === ThumbnailService::SOURCE_GENERATED ? $group['source_file_id'] : null
			);

			$sample   = $group['set'] !== [] ? reset($group['set']) : ($group['old_rows'][0] ?? $group['master']);
			$name     = (string) ($sample['original_name'] ?? $group['master']['original_name'] ?? 'thumbnail');
			$created  = (string) ($sample['created_at'] ?? date('Y-m-d H:i:s'));
			$rep      = $generated['representative'];

			$this->writeManifest($manifest, $group['old_rows']);

			$db = $this->files->db;
			$db->transBegin();

			try {
				$firstId = $this->thumbnails->register((int) $group['item_ids'][0], [
					'path'          => $rep['path'],
					'original_name' => $name,
					'mime_type'     => $rep['mime_type'],
					'extension'     => $rep['extension'],
					'file_size'     => $rep['file_size'],
					'checksum'      => $rep['checksum'],
				], $metadata, $access);

				foreach (array_slice($group['item_ids'], 1) as $itemId) {
					$this->thumbnails->reuse((int) $itemId, $firstId);
				}

				$db->table('item_files')
					->where('kind', ThumbnailService::KIND)
					->where('path', $rep['path'])
					->update(['created_at' => $created]);

				if ($group['old_rows'] !== []) {
					$db->table('item_files')
						->whereIn('id', array_map(static fn (array $row): int => (int) $row['id'], $group['old_rows']))
						->delete();
				}

				if ($db->transStatus() === false) {
					throw new RuntimeException('Database transaction failed.');
				}

				$db->transCommit();
			} catch (Throwable $e) {
				$db->transRollback();

				throw $e;
			}
		} catch (Throwable $e) {
			$this->variants->delete($written);

			throw $e;
		}
	}

	/**
	 * Copy the old variants to the default disk under thumbnails/Y/m/ and verify them.
	 *
	 * @param array<string, array<string, mixed>> $set name => old row
	 * @param list<string> $written Filled with every object written, for rollback
	 * @return array{variants: array<string, array<string, int|string>>, representative: array<string, int|string>}
	 */
	private function copySet(array $set, string $access, array &$written): array
	{
		$target   = $this->storage->disk();
		$variants = [];
		$details  = [];

		foreach (self::VARIANTS as $name) {
			if (! isset($set[$name])) {
				continue;
			}

			$row    = $set[$name];
			$source = $this->storage->disk((string) ($row['disk'] ?: $this->storage->defaultDiskName()));
			$path   = 'thumbnails/' . $this->monthOf($row) . '/' . basename((string) $row['path']);

			$copy = $this->copyVerified($source, (string) $row['path'], $target, $path, $access, (string) ($row['checksum'] ?? ''));
			$written[] = $path;

			$meta = $row['_meta'] ?? ItemFileModel::decodeMetadata($row['metadata'] ?? null);
			$width  = (int) ($meta['width'] ?? 0);
			$height = (int) ($meta['height'] ?? 0);

			if ($width < 1 || $height < 1) {
				[$width, $height] = $copy['dimensions'];
			}

			$variants[$name] = ['path' => $path, 'width' => $width, 'height' => $height, 'size' => $copy['size']];
			$details[$name]  = [
				'checksum'  => $copy['checksum'],
				'mime_type' => (string) $row['mime_type'],
				'extension' => (string) $row['extension'],
			];
		}

		if ($variants === []) {
			throw new RuntimeException('No variant to move.');
		}

		$name = array_key_first($variants);

		return [
			'variants'       => $variants,
			'representative' => [
				'name'      => $name,
				'path'      => $variants[$name]['path'],
				'mime_type' => $details[$name]['mime_type'],
				'extension' => $details[$name]['extension'],
				'file_size' => $variants[$name]['size'],
				'checksum'  => $details[$name]['checksum'],
			],
		];
	}

	/**
	 * @return array{size:int, checksum:string, dimensions:array{0:int,1:int}}
	 */
	private function copyVerified(
		StorageInterface $source,
		string $sourcePath,
		StorageInterface $target,
		string $targetPath,
		string $access,
		string $expectedChecksum
	): array {
		$in  = $source->readStream($sourcePath);
		$tmp = fopen('php://temp/maxmemory:16777216', 'w+b');

		if (! is_resource($in) || $tmp === false) {
			throw new RuntimeException('Unable to read ' . $sourcePath . '.');
		}

		try {
			stream_copy_to_stream($in, $tmp);
		} finally {
			fclose($in);
		}

		rewind($tmp);
		$context = hash_init('sha256');
		hash_update_stream($context, $tmp);
		$checksum = hash_final($context);

		if ($expectedChecksum !== '' && ! hash_equals($expectedChecksum, $checksum)) {
			fclose($tmp);

			throw new RuntimeException('Checksum of ' . $sourcePath . ' differs from the database.');
		}

		rewind($tmp);
		$bytes = (string) stream_get_contents($tmp);
		$size  = strlen($bytes);
		$info  = @getimagesizefromstring($bytes);
		rewind($tmp);

		try {
			$target->writeStream($targetPath, $tmp, ['visibility' => $access]);
		} finally {
			fclose($tmp);
		}

		$back = $target->readStream($targetPath);

		if (! is_resource($back)) {
			throw new RuntimeException('Unable to read back ' . $targetPath . '.');
		}

		$verify = hash_init('sha256');
		hash_update_stream($verify, $back);
		fclose($back);

		if ($target->fileSize($targetPath) !== $size || ! hash_equals($checksum, hash_final($verify))) {
			throw new RuntimeException('Copy of ' . $sourcePath . ' could not be verified.');
		}

		return [
			'size'       => $size,
			'checksum'   => $checksum,
			'dimensions' => [(int) ($info[0] ?? 1), (int) ($info[1] ?? 1)],
		];
	}

	/**
	 * Year/month folder of an old object, else of its creation date.
	 *
	 * @param array<string, mixed> $row
	 */
	private function monthOf(array $row): string
	{
		if (preg_match('#(?:^|/)(\d{4}/\d{2})/#', (string) $row['path'], $match) === 1) {
			return $match[1];
		}

		$time = strtotime((string) ($row['created_at'] ?? ''));

		return date('Y/m', $time !== false ? $time : time());
	}

	/**
	 * One JSON line per old object, so the cleanup knows what to remove.
	 *
	 * @param list<array<string, mixed>> $rows
	 */
	private function writeManifest(?string $manifest, array $rows): void
	{
		if ($manifest === null || $rows === []) {
			return;
		}

		if (! is_dir(dirname($manifest)) && ! mkdir(dirname($manifest), 0750, true) && ! is_dir(dirname($manifest))) {
			throw new RuntimeException('Unable to create the manifest directory.');
		}

		$lines = '';

		foreach ($rows as $row) {
			$lines .= json_encode([
				'item_id' => (int) $row['item_id'],
				'row_id'  => (int) $row['id'],
				'disk'    => (string) ($row['disk'] ?: $this->storage->defaultDiskName()),
				'path'    => (string) $row['path'],
				'size'    => (int) $row['file_size'],
				'sha256'  => (string) ($row['checksum'] ?? ''),
			], JSON_UNESCAPED_SLASHES) . "\n";
		}

		if (file_put_contents($manifest, $lines, FILE_APPEND | LOCK_EX) === false) {
			throw new RuntimeException('Unable to write the manifest.');
		}
	}
}
