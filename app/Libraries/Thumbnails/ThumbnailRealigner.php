<?php

declare(strict_types=1);

namespace App\Libraries\Thumbnails;

use App\Libraries\Storage\S3Storage;
use App\Libraries\Storage\StorageManager;
use App\Models\ItemFileModel;
use Throwable;

/**
 * Moves S3 thumbnail objects into the area their access level asks for.
 *
 * Needed once after the key layout changed (public thumbnails at
 * <prefix>/thumbnails/..., the others under the protected prefix). Each
 * object is copied and verified before the old key is removed. No DB row
 * changes: paths stay the same.
 */
class ThumbnailRealigner
{
	private StorageManager $storage;
	private ItemFileModel $files;

	public function __construct(?StorageManager $storage = null, ?ItemFileModel $files = null)
	{
		$this->storage = $storage ?? service('storage');
		$this->files   = $files ?? new ItemFileModel();
	}

	/**
	 * @return array{ok:int, moved:int, would_move:int, missing:list<string>, failed:list<string>, skipped:int}
	 */
	public function run(bool $execute): array
	{
		$result = ['ok' => 0, 'moved' => 0, 'would_move' => 0, 'missing' => [], 'failed' => [], 'skipped' => 0];

		// One entry per object path; every row of an asset shares its access.
		$objects = [];

		foreach ($this->files->where('kind', ThumbnailService::KIND)->findAll() as $row) {
			$metadata = ItemFileModel::decodeMetadata($row['metadata'] ?? null);

			foreach (ThumbnailService::objectPaths($metadata) as $path) {
				$objects[$path] ??= ['disk' => (string) $row['disk'], 'access' => (string) $row['access']];
			}
		}

		foreach ($objects as $path => $info) {
			try {
				$disk = $this->storage->disk($info['disk'] !== '' ? $info['disk'] : null);

				if (! $disk instanceof S3Storage) {
					$result['skipped']++;

					continue;
				}

				$status = $disk->realignThumbnail($path, $info['access'], ! $execute);
			} catch (Throwable $e) {
				$result['failed'][] = $path . ': ' . $e->getMessage();

				continue;
			}

			match ($status) {
				'ok'         => $result['ok']++,
				'moved'      => $result['moved']++,
				'would-move' => $result['would_move']++,
				default      => $result['missing'][] = $path,
			};
		}

		return $result;
	}
}
