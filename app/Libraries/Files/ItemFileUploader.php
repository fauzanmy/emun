<?php

declare(strict_types=1);

namespace App\Libraries\Files;

use App\Libraries\Images\ImageMetadataExtractor;
use App\Libraries\Storage\StorageInterface;
use App\Libraries\Storage\StorageManager;
use App\Libraries\Thumbnails\ThumbnailService;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use RuntimeException;
use Throwable;

class ItemFileUploader
{
	private const MAX_FILE_SIZE = 104857600; // 100 MiB

	private const MIME_TYPES = [
		'image/jpeg' => [
			'extension' => 'jpg',
			'category'  => 'images',
		],
		'image/png' => [
			'extension' => 'png',
			'category'  => 'images',
		],
		'image/gif' => [
			'extension' => 'gif',
			'category'  => 'images',
		],
		'image/webp' => [
			'extension' => 'webp',
			'category'  => 'images',
		],

		'application/pdf' => [
			'extension' => 'pdf',
			'category'  => 'pdf',
		],
		'application/zip' => [
			'extension' => 'zip',
			'category'  => 'archives',
		],

		'text/plain' => [
			'extension' => 'txt',
			'category'  => 'documents',
		],
		'text/csv' => [
			'extension' => 'csv',
			'category'  => 'documents',
		],
		'application/rtf' => [
			'extension' => 'rtf',
			'category'  => 'documents',
		],
		'text/rtf' => [
			'extension' => 'rtf',
			'category'  => 'documents',
		],

		'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => [
			'extension' => 'docx',
			'category'  => 'documents',
		],
		'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => [
			'extension' => 'xlsx',
			'category'  => 'documents',
		],
		'application/vnd.openxmlformats-officedocument.presentationml.presentation' => [
			'extension' => 'pptx',
			'category'  => 'documents',
		],

		'application/msword' => [
			'extension' => 'doc',
			'category'  => 'documents',
		],
		'application/vnd.ms-excel' => [
			'extension' => 'xls',
			'category'  => 'documents',
		],
		'application/vnd.ms-powerpoint' => [
			'extension' => 'ppt',
			'category'  => 'documents',
		],

		'application/vnd.oasis.opendocument.text' => [
			'extension' => 'odt',
			'category'  => 'documents',
		],
		'application/vnd.oasis.opendocument.spreadsheet' => [
			'extension' => 'ods',
			'category'  => 'documents',
		],
		'application/vnd.oasis.opendocument.presentation' => [
			'extension' => 'odp',
			'category'  => 'documents',
		],

		'audio/mpeg' => [
			'extension' => 'mp3',
			'category'  => 'other',
		],
		'audio/ogg' => [
			'extension' => 'ogg',
			'category'  => 'other',
		],
		'audio/wav' => [
			'extension' => 'wav',
			'category'  => 'other',
		],

		'video/mp4' => [
			'extension' => 'mp4',
			'category'  => 'other',
		],
		'video/webm' => [
			'extension' => 'webm',
			'category'  => 'other',
		],
	];

	/**
	 * GIF is intentionally excluded from generated/manual thumbnails
	 * in this MVP to avoid flattening animated images.
	 */
	private const IMAGE_MIME_TYPES = [
		'image/jpeg',
		'image/png',
		'image/webp',
	];

	private ItemFileModel $fileModel;

	private ImageMetadataExtractor $metadataExtractor;

	private StorageManager $storageManager;

	private ThumbnailService $thumbnails;

	private StoredObjectRemover $remover;

	public function __construct(
		?StorageManager $storageManager = null,
		?ThumbnailService $thumbnails = null
	) {
		$this->fileModel = new ItemFileModel();
		$this->storageManager = $storageManager ?? service('storage');
		$this->metadataExtractor = new ImageMetadataExtractor();
		$this->thumbnails = $thumbnails ?? new ThumbnailService($this->storageManager);
		$this->remover    = new StoredObjectRemover($this->storageManager, $this->fileModel);
	}

	/**
	 * Upload one file.
	 *
	 * Supported kinds:
	 * - original
	 * - attachment
	 *
	 * Thumbnails are never uploaded here; they are assets managed by
	 * ThumbnailService. Uploading a primary image original creates its
	 * thumbnail automatically. A thumbnail failure never fails the upload.
	 *
	 * @return array{
	 *     file_id:int,
	 *     path:string,
	 *     mime_type:string,
	 *     extension:string,
	 *     thumbnail_failed:bool
	 * }
	 */
	public function upload(
		int $itemId,
		UploadedFile $file,
		string $kind,
		bool $isPrimary = false,
		string $access = FileAccessService::ACCESS_PUBLIC
	): array {
		if (! in_array($kind, ['original', 'attachment'], true)) {
			throw new RuntimeException('Invalid file kind.');
		}

		if (! in_array($access, FileAccessService::ACCESS_VALUES, true)) {
			throw new RuntimeException('Invalid file access.');
		}

		// Only original files can be marked as primary.
		$isPrimary = $kind === 'original' && $isPrimary;

		$mimeType = $this->getMimeType($file);
		['extension' => $extension, 'category' => $category] = self::MIME_TYPES[$mimeType];

		$diskName      = $this->storageManager->defaultDiskName();
		$disk          = $this->storageManager->disk($diskName);
		$storedName    = bin2hex(random_bytes(16)) . '.' . $extension;
		$relativePath  = $category . '/' . date('Y/m') . '/' . $storedName;
		$temporaryPath = $file->getTempName();
		$metadata      = $this->metadataExtractor->extract($temporaryPath, $mimeType);

		$fileId = null;
		$stored = false;

		try {
			$checksum = hash_file('sha256', $temporaryPath);

			if (! is_string($checksum)) {
				throw new RuntimeException('Unable to calculate file checksum.');
			}

			$this->writeObject($disk, $temporaryPath, $relativePath);
			$stored = true;

			$insertedId = $this->fileModel->insert([
				'item_id'       => $itemId,
				'kind'          => $kind,
				'original_name' => FileNames::sanitize($file->getClientName()),
				'stored_name'   => $storedName,
				'is_primary'    => $isPrimary,
				'access'        => $access,
				'disk'          => $diskName,
				'path'          => $relativePath,
				'mime_type'     => $mimeType,
				'extension'     => $extension,
				'file_size'     => $disk->fileSize($relativePath),
				'checksum'      => $checksum,
				'created_at'    => date('Y-m-d H:i:s'),
				'metadata'      => $metadata !== null
					? json_encode($metadata, JSON_THROW_ON_ERROR)
					: null,
			]);

			if ($insertedId === false) {
				throw new RuntimeException(
					'Failed to save file record: ' . json_encode($this->fileModel->errors())
				);
			}

			$fileId = (int) $insertedId;

			if ($isPrimary && ! $this->fileModel->clearOtherPrimaryOriginals($itemId, $fileId)) {
				throw new RuntimeException('Failed to update previous primary original files.');
			}

			$thumbnailFailed = $isPrimary
				&& $this->isImageMimeType($mimeType)
				&& ! $this->createThumbnail($itemId, $fileId);

			return [
				'file_id'          => $fileId,
				'path'             => $relativePath,
				'mime_type'        => $mimeType,
				'extension'        => $extension,
				'thumbnail_failed' => $thumbnailFailed,
			];
		} catch (Throwable $e) {
			// Leave neither a record nor an object behind.
			if ($fileId !== null) {
				$this->fileModel->delete($fileId);
			}

			if ($stored) {
				$this->deleteObjectQuietly($disk, $relativePath);
			}

			throw $e;
		}
	}

	private function writeObject(StorageInterface $disk, string $source, string $path): void
	{
		$stream = fopen($source, 'rb');

		if ($stream === false) {
			throw new RuntimeException('Unable to open uploaded file stream.');
		}

		try {
			$disk->writeStream($path, $stream, []);
		} finally {
			if (is_resource($stream)) {
				fclose($stream);
			}
		}
	}

	private function deleteObjectQuietly(StorageInterface $disk, string $path): void
	{
		try {
			$disk->delete($path);
		} catch (Throwable $e) {
			log_message('error', 'Failed to clean up uploaded file {path}: {message}', [
				'path'    => $path,
				'message' => $e->getMessage(),
			]);
		}
	}

	/**
	 * Create the automatic thumbnail of a primary image original.
	 *
	 * Never throws: the original is already stored and must stay valid.
	 * The caller learns about a failure from the return value.
	 */
	private function createThumbnail(int $itemId, int $originalFileId): bool
	{
		try {
			$this->thumbnails->createFromOriginal(
				$itemId,
				$originalFileId,
				$this->currentUserId($itemId)
			);

			return true;
		} catch (Throwable $e) {
			log_message('error', 'Thumbnail creation failed for item {itemId}: {message}', [
				'itemId'  => $itemId,
				'message' => $e->getMessage(),
			]);

			return false;
		}
	}

	/**
	 * The logged-in user, or the item owner outside a request (CLI).
	 */
	private function currentUserId(int $itemId): int
	{
		$userId = function_exists('auth') ? auth()->id() : null;

		if (is_numeric($userId) && (int) $userId > 0) {
			return (int) $userId;
		}

		$item = (new ItemModel())->withDeleted()->find($itemId);

		return (int) ($item['owner_id'] ?? $item['created_by'] ?? 0);
	}




	/**
	 * Check whether a MIME type can be used as a thumbnail.
	 */
	public function isImageMimeType(string $mimeType): bool
	{
		return in_array($mimeType, self::IMAGE_MIME_TYPES, true);
	}

	/**
	 * Delete a file record and its physical file.
	 *
	 * A thumbnail row only detaches the thumbnail from its item; its files
	 * are deleted when no other item uses it. Deleting an original never
	 * touches thumbnails, and deleting a thumbnail never touches originals.
	 *
	 * @return array{deleted:bool}
	 */
	public function deleteFile(int $fileId): array
	{
		$file = $this->fileModel->find($fileId);

		if ($file === null) {
			return ['deleted' => false];
		}

		if (($file['kind'] ?? '') === ThumbnailService::KIND) {
			$this->thumbnails->release($fileId);
		} else {
			$this->deleteStoredFile($file);
		}

		return ['deleted' => true];
	}

	/**
	 * Delete an original or attachment record, then its object when no
	 * other record uses it.
	 *
	 * @param array<string, mixed> $file
	 */
	private function deleteStoredFile(array $file): void
	{
		$disk = $file['disk'] ?? null;
		$path = $file['path'] ?? null;

		if (! is_string($disk) || trim($disk) === '' || ! is_string($path) || trim($path) === '') {
			throw new RuntimeException('Invalid file metadata for deletion.');
		}

		if ($this->fileModel->delete((int) $file['id']) === false) {
			throw new RuntimeException('Failed to delete file record: ' . $file['id']);
		}

		$this->remover->removeUnreferenced([['disk' => $disk, 'path' => $path]]);
	}

	/**
	 * Update file kind and primary status.
	 *
	 * Only original and attachment can be exchanged. Thumbnails are assets:
	 * a file never becomes one by changing its kind, and a thumbnail row
	 * never becomes an original or attachment.
	 *
	 * @return array{updated:bool}
	 */
	public function updateFileKind(
		int $fileId,
		string $newKind,
		bool $isPrimary,
		?string $access = null
	): array {
		if (
			$access !== null
			&& ! in_array($access, FileAccessService::ACCESS_VALUES, true)
		) {
			throw new RuntimeException('Invalid file access.');
		}
		if (! in_array($newKind, ['original', 'attachment'], true)) {
			throw new RuntimeException('Invalid file kind.');
		}

		$file = $this->fileModel->find($fileId);

		if ($file === null) {
			return ['updated' => false];
		}

		if (($file['kind'] ?? '') === ThumbnailService::KIND) {
			throw new RuntimeException(
				'A thumbnail cannot be changed to another kind. Remove it or change the item thumbnail instead.'
			);
		}

		$itemId = (int) $file['item_id'];

		// Only original files can be marked as primary.
		$isPrimary = $newKind === 'original' && $isPrimary;

		// Before the file itself, and outside the transaction because objects
		// are moved: a failure stops here, and never leaves a preview more
		// open than its restricted source.
		if ($access !== null && ThumbnailService::isStricter($access, (string) ($file['access'] ?? ''))) {
			$this->thumbnails->tightenGenerated($fileId, $access);
		}

		$db = db_connect();

		if (! $db->transBegin()) {
			throw new RuntimeException(
				'Unable to start file update transaction.'
			);
		}

		try {
			$updated = $this->fileModel->update($fileId, [
				'kind'       => $newKind,
				'access'     => $access ?? (string) ($file['access'] ?? FileAccessService::ACCESS_PUBLIC),
				'is_primary' => $isPrimary,
			]);

			if (! $updated) {
				throw new RuntimeException(
					'Failed to update file metadata.'
				);
			}

			if ($isPrimary && ! $this->fileModel->clearOtherPrimaryOriginals($itemId, $fileId)) {
				throw new RuntimeException('Failed to update previous primary original files.');
			}

			if ($db->transStatus() === false) {
				throw new RuntimeException(
					'File update transaction failed.'
				);
			}

			if (! $db->transCommit()) {
				throw new RuntimeException(
					'Unable to commit file update transaction.'
				);
			}
		} catch (Throwable $e) {
			$db->transRollback();

			throw $e;
		}

		return ['updated' => true];
	}

	/**
	 * Detect and validate an uploaded file MIME type.
	 */
	public function getMimeType(UploadedFile $file): string
	{
		if (
			! $file->isValid()
			|| $file->hasMoved()
			|| $file->getError() !== UPLOAD_ERR_OK
		) {
			throw new RuntimeException('Invalid uploaded file.');
		}

		$fileSize = $file->getSize();

		if ($fileSize <= 0 || $fileSize > self::MAX_FILE_SIZE) {
			throw new RuntimeException('Invalid file size.');
		}

		$temporaryPath = $file->getTempName();

		if (
			! is_file($temporaryPath)
			|| ! is_readable($temporaryPath)
		) {
			throw new RuntimeException('Uploaded file is unavailable.');
		}

		$mimeType = MimeDetector::detect($temporaryPath);

		if (
			$mimeType === null
			|| ! isset(self::MIME_TYPES[$mimeType])
		) {
			throw new RuntimeException(
				'This file type is not allowed.'
			);
		}

		return $mimeType;
	}
}