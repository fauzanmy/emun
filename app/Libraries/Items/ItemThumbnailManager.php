<?php

declare(strict_types=1);

namespace App\Libraries\Items;

use App\Libraries\Thumbnails\ThumbnailAccessService;
use App\Libraries\Thumbnails\ThumbnailService;
use App\Libraries\Thumbnails\ThumbnailUrlResolver;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use Throwable;

/**
 * Applies a thumbnail change (upload, Media Gallery reuse, or removal) to
 * an item.
 *
 * Thumbnails are assets owned by ThumbnailService; this class only decides
 * which action applies and how to report it. No HTTP concerns here.
 */
class ItemThumbnailManager
{
	private ItemFileModel $fileModel;
	private ItemModel $itemModel;

	public function __construct(
		private ThumbnailService $thumbnails,
		?ItemFileModel $fileModel = null,
		?ItemModel $itemModel = null
	) {
		$this->fileModel = $fileModel ?? new ItemFileModel();
		$this->itemModel = $itemModel ?? new ItemModel();
	}

	/**
	 * Apply the requested thumbnail change. Precedence: new upload, then
	 * Gallery asset, then removal.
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
				$this->thumbnails->createFromUpload(
					$itemId,
					$cover->getTempName(),
					$this->displayName($cover->getClientName()),
					$this->userId($itemId)
				);
			} catch (Throwable $e) {
				log_message(
					'error',
					'Thumbnail replacement failed for item {itemId}: {message}',
					['itemId' => $itemId, 'message' => $e->getMessage()]
				);

				return $this->outcome(
					'warning',
					'Item updated, but thumbnail replacement failed.',
					'back'
				);
			}
		} elseif ($libraryFileId > 0) {
			$source = $this->fileModel->find($libraryFileId);

			if ($source === null || ! $this->canUseMediaSource($source)) {
				return $this->outcome(
					'warning',
					'Item updated, but the selected thumbnail is not available.',
					'back'
				);
			}

			try {
				$this->thumbnails->replaceWithAsset($itemId, (int) $source['id']);
			} catch (Throwable $e) {
				log_message(
					'error',
					'Attaching thumbnail failed for item {itemId}: {message}',
					['itemId' => $itemId, 'message' => $e->getMessage()]
				);

				return $this->outcome(
					'warning',
					'Item updated, but the selected thumbnail could not be used.',
					'back'
				);
			}
		} elseif ($removeCover) {
			try {
				$this->thumbnails->removeFromItem($itemId);
			} catch (Throwable $e) {
				log_message(
					'error',
					'Removing thumbnail failed for item {itemId}: {message}',
					['itemId' => $itemId, 'message' => $e->getMessage()]
				);

				return $this->outcome(
					'warning',
					'Item updated, but the thumbnail could not be removed.',
					'index'
				);
			}
		}

		return $this->outcome('success', 'Item updated.', 'index');
	}

	/**
	 * The item's thumbnail as the dashboard shows it, or null when the item
	 * has none or the user may not see it.
	 *
	 * The image URL is a direct URL for a public asset and the protected
	 * endpoint otherwise, so nothing is read from storage here.
	 *
	 * @return array{id: int, name: string, url: string, source: string, access: string, usage_count: int}|null
	 */
	public function dashboardThumbnail(int $itemId, ?object $user = null): ?array
	{
		$user ??= auth()->user();
		$row    = $this->thumbnails->itemRows($itemId)[0] ?? null;
		$access = new ThumbnailAccessService();

		if ($row === null || $user === null || $access->decide($row, $user) !== ThumbnailAccessService::ALLOW) {
			return null;
		}

		$metadata = ItemFileModel::decodeMetadata($row['metadata'] ?? null);

		return [
			'id'          => (int) $row['id'],
			'name'        => (string) $row['original_name'],
			'url'         => (new ThumbnailUrlResolver())->url($row, 'medium') ?? '',
			'source'      => (string) ($metadata['source'] ?? ThumbnailService::SOURCE_GENERATED),
			'access'      => $access->accessOf($row),
			'usage_count' => $this->thumbnails->usageCount((string) $row['path']),
		];
	}

	/**
	 * Whether the current user may reuse a thumbnail asset: they need
	 * media.use and must be allowed to see the asset itself. The item that
	 * first used it does not matter.
	 *
	 * @param array<string, mixed> $source
	 */
	public function canUseMediaSource(array $source, ?object $user = null): bool
	{
		$user ??= auth()->user();

		return $user !== null
			&& ($source['kind'] ?? '') === ThumbnailService::KIND
			&& $user->can('media.use')
			&& (new ThumbnailAccessService())->decide($source, $user) === ThumbnailAccessService::ALLOW;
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

	/**
	 * The logged-in user, or the item owner when there is no session.
	 */
	private function userId(int $itemId): int
	{
		$userId = auth()->id();

		if (is_numeric($userId) && (int) $userId > 0) {
			return (int) $userId;
		}

		$item = $this->itemModel->find($itemId);

		return (int) ($item['owner_id'] ?? 0);
	}

	/**
	 * A file name that is safe to store and show.
	 */
	private function displayName(string $name): string
	{
		$name = preg_replace('/[\x00-\x1F\x7F]+/u', '', basename(str_replace('\\', '/', $name))) ?? '';
		$name = mb_substr(trim($name), 0, 200);

		return $name !== '' ? $name : 'thumbnail';
	}
}
