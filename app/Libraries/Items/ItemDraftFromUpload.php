<?php

declare(strict_types=1);

namespace App\Libraries\Items;

use App\Libraries\Files\FileNames;
use App\Libraries\Files\ItemFileUploader;
use App\Models\ItemModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use RuntimeException;
use Throwable;

/**
 * Batch upload: every file becomes a draft item without a collection,
 * with the file as its primary original.
 */
final class ItemDraftFromUpload
{
	private const MAX_TITLE_LENGTH = 500;

	private const DATASET_TYPES = [
		'text/csv',
		'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		'application/vnd.ms-excel',
		'application/vnd.oasis.opendocument.spreadsheet',
	];

	private ItemModel $items;

	private ItemFileUploader $uploader;

	public function __construct(?ItemModel $items = null, ?ItemFileUploader $uploader = null)
	{
		$this->items    = $items ?? new ItemModel();
		$this->uploader = $uploader ?? new ItemFileUploader();

		helper('ulid');
	}

	/**
	 * Create one draft per file. A failed file never stops the others.
	 *
	 * @param list<mixed> $files Entries of getFileMultiple().
	 *
	 * @return list<array{success: bool, name: string, item?: array<string, mixed>|null, message?: string}>
	 */
	public function createAll(array $files, int $userId): array
	{
		$results = [];

		foreach ($files as $file) {
			if (! $file instanceof UploadedFile) {
				$results[] = [
					'success' => false,
					'name'    => 'Unknown file',
					'message' => 'Invalid upload data.',
				];

				continue;
			}

			$name = FileNames::sanitize($file->getClientName());

			try {
				$results[] = [
					'success' => true,
					'name'    => $name,
					'item'    => $this->items->find($this->create($file, $userId)),
				];
			} catch (Throwable $e) {
				log_message('error', 'Draft upload failed for {filename}: {message}', [
					'filename' => $name,
					'message'  => $e->getMessage(),
				]);

				$results[] = [
					'success' => false,
					'name'    => $name,
					'message' => 'File could not be processed.',
				];
			}
		}

		return $results;
	}

	/**
	 * Create a draft item from one file and return its id.
	 *
	 * The file type is checked before the item exists; when storing the
	 * file fails, the new item is purged again.
	 *
	 * @throws RuntimeException
	 */
	public function create(UploadedFile $file, int $userId): int
	{
		$mimeType = $this->uploader->getMimeType($file);
		$title    = self::titleFromFilename($file->getClientName());

		$itemId = $this->items->insert([
			'ulid'            => generate_ulid(),
			'collection_id'   => null,
			'created_by'      => $userId,
			'owner_id'        => $userId,
			'title'           => $title,
			'slug'            => $this->items->generateUniqueSlug($title),
			'item_type'       => self::itemTypeFor($mimeType),
			'metadata_schema' => null,
			'metadata'        => null,
			'status'          => 'draft',
		]);

		if ($itemId === false) {
			throw new RuntimeException('Item creation failed: ' . json_encode($this->items->errors()));
		}

		$itemId = (int) $itemId;

		try {
			$this->uploader->upload($itemId, $file, 'original', true);
		} catch (Throwable $e) {
			$this->items->delete($itemId, true);

			throw $e;
		}

		return $itemId;
	}

	/**
	 * "annual_report  2025.pdf" becomes "annual report 2025".
	 */
	public static function titleFromFilename(string $filename): string
	{
		$title = pathinfo(FileNames::sanitize($filename), PATHINFO_FILENAME);
		$title = trim(preg_replace('/[\s_]+/u', ' ', $title) ?? '');

		if ($title === '') {
			$title = 'Untitled Item';
		}

		return mb_substr($title, 0, self::MAX_TITLE_LENGTH);
	}

	/**
	 * A conservative item type from the detected MIME type.
	 */
	public static function itemTypeFor(string $mimeType): string
	{
		return match (true) {
			str_starts_with($mimeType, 'image/')           => 'image',
			str_starts_with($mimeType, 'audio/')           => 'audio',
			str_starts_with($mimeType, 'video/')           => 'video',
			in_array($mimeType, self::DATASET_TYPES, true) => 'dataset',
			default                                        => 'document',
		};
	}
}
