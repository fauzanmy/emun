<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\ItemFileModel;
use App\Models\ItemModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use Throwable;

/**
 * Applies a cover change (upload, media-library reuse, or removal) to an
 * item and keeps the public thumbnail copies synchronized.
 *
 * The result tells the controller how to respond; no HTTP concerns here.
 */
class ItemCoverManager
{
	private ItemFileModel $fileModel;
	private ItemModel $itemModel;

	public function __construct(
		private ItemFileUploader $uploader,
		private ThumbnailVisibilitySynchronizer $synchronizer,
		?ItemFileModel $fileModel = null,
		?ItemModel $itemModel = null
	) {
		$this->fileModel = $fileModel ?? new ItemFileModel();
		$this->itemModel = $itemModel ?? new ItemModel();
	}

	/**
	 * Apply the requested cover change. Precedence: new upload, then
	 * library file, then removal.
	 *
	 * @return array{level: string, message: string, redirect: string}
	 *         level: success|warning, redirect: back|index
	 */
	public function apply(
		int $itemId,
		?UploadedFile $cover,
		int $libraryFileId,
		bool $removeCover
	): array {
		if (
			$cover !== null
			&& $cover->isValid()
			&& $cover->getError() !== UPLOAD_ERR_NO_FILE
		) {
			try {
				$this->uploader->upload($itemId, $cover, 'thumbnail');
			} catch (Throwable $e) {
				log_message(
					'error',
					'Thumbnail replacement failed for item {itemId}: {message}',
					['itemId' => $itemId, 'message' => $e->getMessage()]
				);

				$message = 'Item updated, but thumbnail replacement failed.';

				if (! $this->synchronizer->sync($itemId)) {
					$message .= ' Public thumbnail synchronization also failed. '
						. 'Please check the application log.';
				}

				return $this->outcome('warning', $message, 'back');
			}
		} elseif ($libraryFileId > 0) {
			$source = $this->fileModel->find($libraryFileId);

			if ($source === null || ! $this->canUseMediaSource($source)) {
				$this->synchronizer->sync($itemId);

				return $this->outcome(
					'warning',
					'Item updated, but the selected media is not available.',
					'back'
				);
			}

			try {
				$this->uploader->attachManualThumbnail(
					$itemId,
					(int) $source['id']
				);
			} catch (Throwable $e) {
				log_message(
					'error',
					'Attaching media failed for item {itemId}: {message}',
					['itemId' => $itemId, 'message' => $e->getMessage()]
				);

				$this->synchronizer->sync($itemId);

				return $this->outcome(
					'warning',
					'Item updated, but the selected media could not be attached.',
					'back'
				);
			}
		} elseif ($removeCover) {
			if (! $this->uploader->removeManualCover($itemId)) {
				return $this->outcome(
					'warning',
					'Item updated and manual cover removed, but public thumbnail '
					. 'synchronization failed. Please check the application log.',
					'index'
				);
			}
		}

		// Re-evaluate publication status and collection visibility.
		if (! $this->synchronizer->sync($itemId)) {
			return $this->outcome(
				'warning',
				'Item updated, but public thumbnail synchronization failed. '
				. 'Please check the application log.',
				'index'
			);
		}

		return $this->outcome('success', 'Item updated.', 'index');
	}

	/**
	 * Find the manually uploaded thumbnail.
	 *
	 * @return array<string, mixed>|null
	 */
	public function findManualCover(int $itemId): ?array
	{
		$files = $this->fileModel
			->where('item_id', $itemId)
			->where('kind', 'thumbnail')
			->orderBy('id', 'DESC')
			->findAll();

		foreach ($files as $file) {
			$metadata = ItemFileModel::decodeMetadata(
				$file['metadata'] ?? null
			);

			if (($metadata['source'] ?? null) === 'manual') {
				return $file;
			}
		}

		return null;
	}

	/**
	 * Whether the current user may reuse a media source file.
	 *
	 * find() skips soft-deleted items: media of trashed items is not
	 * reusable by anyone. A lock on the source does not matter, since
	 * reusing only reads the source.
	 *
	 * @param array<string, mixed> $source
	 */
	public function canUseMediaSource(array $source): bool
	{
		$sourceItem = $this->itemModel->find((int) $source['item_id']);

		return $sourceItem !== null
			&& (new ItemPolicy())->canManageFiles($sourceItem, true);
	}

	/**
	 * @return array{level: string, message: string, redirect: string}
	 */
	private function outcome(string $level, string $message, string $redirect): array
	{
		return [
			'level'    => $level,
			'message'  => $message,
			'redirect' => $redirect,
		];
	}
}