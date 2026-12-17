<?php

declare(strict_types=1);

namespace App\Libraries\Files;

use App\Libraries\Storage\StorageManager;
use App\Models\ItemFileModel;
use Throwable;

/**
 * Deletes physical objects whose item_files records are already gone.
 *
 * One object (disk, path) may be shared by several records, so an object
 * is deleted only when no record refers to it any longer. Failures are
 * logged, never raised: the records are already deleted, and an orphaned
 * object is safer than deleting one that is still in use.
 */
final class StoredObjectRemover
{
	private StorageManager $storage;

	private ItemFileModel $files;

	public function __construct(?StorageManager $storage = null, ?ItemFileModel $files = null)
	{
		$this->storage = $storage ?? service('storage');
		$this->files   = $files ?? new ItemFileModel();
	}

	/**
	 * Call after the records have been deleted.
	 *
	 * @param list<array{disk: string, path: string}> $objects
	 */
	public function removeUnreferenced(array $objects): void
	{
		if ($objects === []) {
			return;
		}

		try {
			$stillReferenced = $this->files->findReferencedObjects($objects);
		} catch (Throwable $e) {
			log_message('error', 'Reference check failed; physical deletion skipped: {message}', [
				'message' => $e->getMessage(),
			]);

			return;
		}

		$handled = [];

		foreach ($objects as $object) {
			$key = ItemFileModel::objectKey($object['disk'], $object['path']);

			if (isset($stillReferenced[$key]) || isset($handled[$key])) {
				continue;
			}

			$handled[$key] = true;

			try {
				$this->storage->disk($object['disk'])->delete($object['path']);
			} catch (Throwable $e) {
				log_message('error', 'Failed to delete stored file on disk {disk} at {path}: {message}', [
					'disk'    => $object['disk'],
					'path'    => $object['path'],
					'message' => $e->getMessage(),
				]);
			}
		}
	}
}
