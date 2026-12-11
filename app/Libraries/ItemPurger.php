<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Libraries\Storage\StorageManager;
use App\Models\ItemCounterModel;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use League\Flysystem\Visibility;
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

		if (! $this->deleteRecords($id, $itemModel, $fileModel)) {
			return false;
		}

		$this->deletePhysicalFiles($id, $storedFiles, $fileModel);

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
		$previewService = new ItemImagePreviewService($this->storage);
		foreach ($storedFiles as $file) {
			try {
				$previewService->deleteForSource($file['id'], $file['disk']);
			} catch (Throwable $e) {
				log_message('warning', 'Failed to delete preview cache while purging item {itemId}: {message}', [
					'itemId' => $id,
					'message' => $e->getMessage(),
				]);
			}
		}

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

		// Reconcile S3 ACLs for thumbnail objects still shared by other items.
		foreach ($storedFiles as $file) {
			if (($file['kind'] ?? '') !== 'thumbnail' || $file['disk'] !== 's3') {
				continue;
			}

			$key = ItemFileModel::objectKey($file['disk'], $file['path']);
			if (! isset($stillReferenced[$key])) {
				continue;
			}

			try {
				$disk = $this->storage->disk('s3');
				if ($disk->publicUrl($file['path']) === null) {
					throw new RuntimeException('S3_PUBLIC_URL is required for public S3 thumbnails.');
				}
				$disk->setVisibility(
					$file['path'],
					$fileModel->hasPublicThumbnailReference('s3', $file['path'])
						? Visibility::PUBLIC
						: Visibility::PRIVATE
				);
			} catch (Throwable $e) {
				log_message('error', 'Failed to reconcile shared thumbnail visibility while purging item {itemId}: {message}', [
					'itemId' => $id,
					'message' => $e->getMessage(),
				]);
			}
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