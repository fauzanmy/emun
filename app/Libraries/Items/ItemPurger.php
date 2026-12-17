<?php

declare(strict_types=1);

namespace App\Libraries\Items;

use App\Libraries\Storage\StorageManager;
use App\Libraries\Thumbnails\ThumbnailService;
use App\Models\ItemCounterModel;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use RuntimeException;
use Throwable;

/**
 * Permanently deletes a trashed item together with its file records,
 * counters, and physical files.
 *
 * Authorization is the caller's responsibility. Physical files are
 * deleted through the configured storage disk after the database
 * transaction has committed, and only when no other item_files record
 * still references the same (disk, path) object.
 */
class ItemPurger
{
	public function __construct(private StorageManager $storage)
	{
	}

	/**
	 * @return bool False when the item does not exist, is not in the trash,
	 *              or the database deletion failed. True once the database
	 *              deletion succeeded (physical cleanup failures are logged).
	 */
	public function purge(int $id): bool
	{
		$itemModel = new ItemModel();

		$item = $itemModel
			->withDeleted()
			->find($id);

		if ($item === null || $item['deleted_at'] === null) {
			return false;
		}

		$fileModel = new ItemFileModel();

		// Collect storage metadata before deleting database records.
		$storedFiles = $this->collectStoredFiles($id, $fileModel);
		$thumbnails  = $fileModel
			->where('item_id', $id)
			->where('kind', ThumbnailService::KIND)
			->findAll();

		if (! $this->deleteRecords($id, $itemModel, $fileModel)) {
			return false;
		}

		$this->deletePhysicalFiles($id, $storedFiles, $fileModel);

		// Thumbnail assets are shared: their files go only when no other
		// item (trashed ones included) still uses them.
		try {
			(new ThumbnailService($this->storage))->releaseUnused($thumbnails);
		} catch (Throwable $e) {
			log_message('error', 'Thumbnail cleanup failed while purging item {itemId}: {message}', [
				'itemId'  => $id,
				'message' => $e->getMessage(),
			]);
		}

		return true;
	}

	/**
	 * @return list<array{id: int, kind: string, disk: string, path: string}>
	 */
	private function collectStoredFiles(int $id, ItemFileModel $fileModel): array
	{
		$files = $fileModel
			->where('item_id', $id)
			->findAll();

		$storedFiles = [];

		foreach ($files as $file) {
			// Thumbnail assets are handled by ThumbnailService.
			if (($file['kind'] ?? '') === ThumbnailService::KIND) {
				continue;
			}

			$path = $file['path'] ?? null;

			if (! is_string($path) || trim($path) === '') {
				log_message(
					'error',
					'Invalid file path while purging item {itemId}.',
					['itemId' => $id]
				);

				continue;
			}

			// Legacy records without a disk value are assumed to use
			// the original local storage disk.
			$diskName = $file['disk'] ?? 'local';

			if (! is_string($diskName) || trim($diskName) === '') {
				$diskName = 'local';
			}

			$storedFiles[] = [
				'id'   => (int) $file['id'],
				'kind' => (string) ($file['kind'] ?? ''),
				'disk' => $diskName,
				'path' => $path,
			];
		}

		return $storedFiles;
	}

	private function deleteRecords(
		int $id,
		ItemModel $itemModel,
		ItemFileModel $fileModel
	): bool {
		$db = \Config\Database::connect();

		if (! $db->transBegin()) {
			return false;
		}

		try {
			$fileModel->where('item_id', $id)->delete();

			(new ItemCounterModel())
				->where('item_id', $id)
				->delete();

			$itemModel->delete($id, true);

			if ($db->transStatus() === false) {
				throw new RuntimeException(
					'Database transaction failed while purging item.'
				);
			}

			if (! $db->transCommit()) {
				throw new RuntimeException(
					'Unable to commit item purge transaction.'
				);
			}
		} catch (Throwable $e) {
			$db->transRollback();

			log_message(
				'error',
				'Failed to purge item {itemId}: {message}',
				[
					'itemId'  => $id,
					'message' => $e->getMessage(),
				]
			);

			return false;
		}

		return true;
	}

	/**
	 * Remove physical objects that no other item_files record references.
	 *
	 * @param list<array{id: int, kind: string, disk: string, path: string}> $storedFiles
	 */
	private function deletePhysicalFiles(
		int $id,
		array $storedFiles,
		ItemFileModel $fileModel
	): void {
		try {
			$stillReferenced = $fileModel
				->findReferencedObjects($storedFiles);
		} catch (Throwable $e) {
			log_message(
				'error',
				'Reference check failed while purging item {itemId}; '
				. 'physical deletion skipped: {message}',
				[
					'itemId'  => $id,
					'message' => $e->getMessage(),
				]
			);

			return;
		}

		$handled = [];

		foreach ($storedFiles as $file) {
			$key = ItemFileModel::objectKey($file['disk'], $file['path']);

			if (isset($stillReferenced[$key]) || isset($handled[$key])) {
				continue;
			}

			$handled[$key] = true;

			try {
				$this->storage->disk($file['disk'])->delete($file['path']);
			} catch (Throwable $e) {
				log_message(
					'error',
					'Failed to delete file while purging item {itemId}. '
					. 'Disk: {disk}, Path: {path}, Error: {message}',
					[
						'itemId'  => $id,
						'disk'    => $file['disk'],
						'path'    => $file['path'],
						'message' => $e->getMessage(),
					]
				);
			}
		}
	}
}