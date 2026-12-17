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

	public function __construct(
		?StorageManager $storageManager = null,
		?ThumbnailService $thumbnails = null
	) {
		$this->fileModel = new ItemFileModel();
		$this->storageManager = $storageManager ?? service('storage');
		$this->metadataExtractor = new ImageMetadataExtractor();
		$this->thumbnails = $thumbnails ?? new ThumbnailService($this->storageManager);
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

		$fileInfo = self::MIME_TYPES[$mimeType];

		$extension = $fileInfo['extension'];
		$category  = $fileInfo['category'];

		$originalName = $this->sanitizeFilename(
			$file->getClientName()
		);

		$diskName = $this->storageManager->defaultDiskName();
		$disk = $this->storageManager->disk($diskName);

		$datePath = date('Y/m');

		$relativeDirectory = $category . '/' . $datePath;

		$storedName = bin2hex(random_bytes(16)) . '.' . $extension;
		$relativePath = $relativeDirectory . '/' . $storedName;

		$temporaryPath = $file->getTempName();

		$metadata = $this->metadataExtractor->extract(
			$temporaryPath,
			$mimeType
		);

		$fileId = null;
		$stored = false;
		$thumbnailFailed = false;

		try {
			$checksum = hash_file('sha256', $temporaryPath);

			if (! is_string($checksum)) {
				throw new RuntimeException(
					'Unable to calculate file checksum.'
				);
			}

			$stream = fopen($temporaryPath, 'rb');

			if ($stream === false) {
				throw new RuntimeException(
					'Unable to open uploaded file stream.'
				);
			}

			try {
				$disk->writeStream(
					$relativePath,
					$stream,
					[]
				);

				$stored = true;
			} finally {
				if (is_resource($stream)) {
					fclose($stream);
				}
			}

			$storedSize = $disk->fileSize($relativePath);

			$insertedId = $this->fileModel->insert([
				'item_id'       => $itemId,
				'kind'          => $kind,
				'original_name' => $originalName,
				'stored_name'   => $storedName,
				'is_primary'    => $isPrimary,
				'access'        => $access,
				'disk'          => $diskName,
				'path'          => $relativePath,
				'mime_type'     => $mimeType,
				'extension'     => $extension,
				'file_size'     => $storedSize,
				'checksum'      => $checksum,
				'created_at'    => date('Y-m-d H:i:s'),
				'metadata'      => $metadata !== null
					? json_encode($metadata, JSON_THROW_ON_ERROR)
					: null,
			]);

			if ($insertedId === false) {
				throw new RuntimeException(
					'Failed to save file record: '
					. json_encode($this->fileModel->errors())
				);
			}

			$fileId = (int) $insertedId;

			if ($kind === 'original' && $isPrimary) {
				$updated = db_connect()
					->table('item_files')
					->where('item_id', $itemId)
					->where('kind', 'original')
					->where('id !=', $fileId)
					->where('is_primary', true)
					->update([
						'is_primary' => false,
					]);

				if ($updated === false) {
					throw new RuntimeException(
						'Failed to update previous primary original files.'
					);
				}
			}

			if (
				$kind === 'original'
				&& $isPrimary
				&& $this->isImageMimeType($mimeType)
			) {
				$thumbnailFailed = ! $this->createThumbnail($itemId, $fileId);
			}

			return [
				'file_id'                => $fileId,
				'path'                   => $relativePath,
				'mime_type'              => $mimeType,
				'extension'              => $extension,
				'thumbnail_failed'       => $thumbnailFailed,
			];

		} catch (Throwable $e) {
			if ($fileId !== null) {
				$this->fileModel->delete($fileId);
			}

			if ($stored) {
				try {
					$disk->delete($relativePath);
				} catch (Throwable $cleanupException) {
					log_message(
						'error',
						'Failed to clean up uploaded file {path}: {message}',
						[
							'path'    => $relativePath,
							'message' => $cleanupException->getMessage(),
						]
					);
				}
			}

			throw $e;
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
	 * Delete database records transactionally, then remove physical files.
	 *
	 * @param array<int, array<string, mixed>> $files
	 */
	private function deleteRecordsAndFiles(array $files): void
	{
		if ($files === []) {
			return;
		}

		$records = [];
		$seenIds = [];

		foreach ($files as $file) {
			$id = (int) ($file['id'] ?? 0);
			$diskName = $file['disk'] ?? null;
			$path = $file['path'] ?? null;

			if (
				$id <= 0
				|| ! is_string($diskName)
				|| trim($diskName) === ''
				|| ! is_string($path)
				|| trim($path) === ''
			) {
				throw new RuntimeException(
					'Invalid file metadata for deletion.'
				);
			}

			if (isset($seenIds[$id])) {
				continue;
			}

			$seenIds[$id] = true;

			$records[] = [
				'id'   => $id,
				'kind' => (string) ($file['kind'] ?? ''),
				'disk' => $diskName,
				'path' => $path,
			];
		}

		if ($records === []) {
			return;
		}

		$db = db_connect();

		if (! $db->transBegin()) {
			throw new RuntimeException(
				'Unable to start file deletion transaction.'
			);
		}

		try {
			foreach ($records as $record) {
				if ($this->fileModel->delete($record['id']) === false) {
					throw new RuntimeException(
						'Failed to delete file record: ' . $record['id']
					);
				}
			}

			if ($db->transStatus() === false) {
				throw new RuntimeException(
					'File deletion transaction failed.'
				);
			}

			if (! $db->transCommit()) {
				throw new RuntimeException(
					'Unable to commit file deletion transaction.'
				);
			}
		} catch (Throwable $e) {
			$db->transRollback();

			throw $e;
		}

		// A physical object may be shared by other item_files records.
		// Delete only objects that no record references any longer.
		try {
			$stillReferenced = $this->fileModel
				->findReferencedObjects($records);
		} catch (Throwable $e) {
			// An orphaned object is safer than deleting one in use.
			log_message(
				'error',
				'Reference check failed; physical deletion skipped: {message}',
				['message' => $e->getMessage()]
			);

			return;
		}

		$handled = [];

		foreach ($records as $record) {
			$key = ItemFileModel::objectKey(
				$record['disk'],
				$record['path']
			);

			if (isset($stillReferenced[$key]) || isset($handled[$key])) {
				continue;
			}

			$handled[$key] = true;

			try {
				$this->storageManager
					->disk($record['disk'])
					->delete($record['path']);
			} catch (Throwable $e) {
				log_message(
					'error',
					'Failed to delete stored file on disk {disk} at {path}: {message}',
					[
						'disk'    => $record['disk'],
						'path'    => $record['path'],
						'message' => $e->getMessage(),
					]
				);
			}
		}
	}

	/**
	 * Detect MIME type from actual uploaded file content.
	 */
	private function detectMimeType(string $path): ?string
	{
		if (! function_exists('finfo_open')) {
			return null;
		}

		$finfo = finfo_open(FILEINFO_MIME_TYPE);

		if ($finfo === false) {
			return null;
		}

		try {
			$mimeType = finfo_file($finfo, $path);

			if (! is_string($mimeType) || $mimeType === '') {
				return null;
			}

			return strtolower(trim($mimeType));
		} finally {
			finfo_close($finfo);
		}
	}

	/**
	 * Get a sanitized filename.
	 */
	private function sanitizeFilename(string $filename): string
	{
		$filename = str_replace('\\', '/', $filename);
		$filename = basename($filename);

		$filename = preg_replace(
			'/[\x00-\x1F\x7F]/',
			'',
			$filename
		) ?? '';

		$filename = trim($filename);

		return $filename !== '' ? $filename : 'file';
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
			$this->deleteRecordsAndFiles([$file]);
		}

		return ['deleted' => true];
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

			if ($newKind === 'original' && $isPrimary) {
				$cleared = $db
					->table('item_files')
					->where('item_id', $itemId)
					->where('kind', 'original')
					->where('id !=', $fileId)
					->where('is_primary', true)
					->update([
						'is_primary' => false,
					]);

				if ($cleared === false) {
					throw new RuntimeException(
						'Failed to update previous primary original files.'
					);
				}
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

		$mimeType = $this->detectMimeType($temporaryPath);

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