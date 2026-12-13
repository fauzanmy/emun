<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Libraries\Storage\StorageInterface;
use App\Libraries\Storage\StorageManager;
use App\Models\CollectionModel;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use League\Flysystem\Visibility;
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

	private ImageVariantGenerator $thumbnailGenerator;

	private ImageMetadataExtractor $metadataExtractor;

	private StorageManager $storageManager;

	private ThumbnailVisibilitySynchronizer $thumbnailSynchronizer;

	public function __construct(
		?StorageManager $storageManager = null,
		?ThumbnailVisibilitySynchronizer $thumbnailSynchronizer = null
	) {
		$this->fileModel = new ItemFileModel();
		$this->storageManager = $storageManager ?? service('storage');
		$this->thumbnailGenerator = new ImageVariantGenerator();
		$this->metadataExtractor = new ImageMetadataExtractor();

		$this->thumbnailSynchronizer = $thumbnailSynchronizer
			?? new ThumbnailVisibilitySynchronizer($this->storageManager);
	}

	/**
	 * Upload one file.
	 *
	 * Supported kinds:
	 * - original
	 * - thumbnail
	 * - attachment
	 *
	 * @return array{
	 *     file_id:int,
	 *     path:string,
	 *     mime_type:string,
	 *     extension:string,
	 *     thumbnail_sync_failed:bool
	 * }
	 */
	public function upload(
		int $itemId,
		UploadedFile $file,
		string $kind,
		bool $isPrimary = false,
		string $access = FileAccessService::ACCESS_PUBLIC
	): array {
		if (! in_array(
			$kind,
			['original', 'thumbnail', 'attachment'],
			true
		)) {
			throw new RuntimeException('Invalid file kind.');
		}

		if (! in_array($access, FileAccessService::ACCESS_VALUES, true)) {
			throw new RuntimeException('Invalid file access.');
		}

		// Thumbnails are decorative and always public.
		if ($kind === 'thumbnail') {
			$access = FileAccessService::ACCESS_PUBLIC;
		}

		// Only original files can be marked as primary.
		$isPrimary = $kind === 'original' && $isPrimary;

		$mimeType = $this->getMimeType($file);

		if (
			$kind === 'thumbnail'
			&& ! $this->isImageMimeType($mimeType)
		) {
			throw new RuntimeException(
				'Thumbnails must be JPEG, PNG, or WebP.'
			);
		}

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

		if ($kind === 'thumbnail') {
			$metadata ??= [];
			$metadata['source'] = 'manual';
		}

		$fileId = null;
		$stored = false;
		$thumbnailSyncFailed = false;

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
				// Thumbnail names are random per generation and never overwritten.
				$writeConfig = $kind === 'thumbnail'
					? [
						'visibility'  => Visibility::PRIVATE,
						'CacheControl' => 'public, max-age=31536000, immutable',
					]
					: [];

				$disk->writeStream(
					$relativePath,
					$stream,
					$writeConfig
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

			if ($kind === 'thumbnail') {
				// Manual thumbnail replaces all existing thumbnails.
				$this->removePreviousFiles(
					$itemId,
					'thumbnail',
					$fileId
				);

				if ($this->isPublicItem($itemId)) {
					$this->generateVariantsFromFile($itemId, $fileId);
				} else {
					// Draft/private items only get a lazy one-size preview when requested.
					$this->removeGeneratedThumbnails($itemId);
				}

				$thumbnailSyncFailed = ! $this->thumbnailSynchronizer->sync($itemId);
			} elseif (
				$kind === 'original'
				&& $this->isImageMimeType($mimeType)
			) {
				if ($this->isPublicItem($itemId)) {
					$this->generatePrimaryOriginalThumbnail($itemId);
				} else {
					$this->removeGeneratedThumbnails($itemId);
				}

				$thumbnailSyncFailed = ! $this->thumbnailSynchronizer->sync($itemId);
			}

			return [
				'file_id'                => $fileId,
				'path'                   => $relativePath,
				'mime_type'              => $mimeType,
				'extension'              => $extension,
				'thumbnail_sync_failed'  => $thumbnailSyncFailed,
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
	 * Generate responsive variants from the preferred source image.
	 * A manual thumbnail remains the master source when present.
	 */
	private function generatePrimaryOriginalThumbnail(int $itemId): void
	{
		$sourceFile = $this->findManualThumbnail($itemId);

		if ($sourceFile === null) {
			$sourceFile = $this->fileModel
				->where('item_id', $itemId)
				->where('kind', 'original')
				->orderBy('is_primary', 'DESC')
				->orderBy('id', 'ASC')
				->first();
		}

		if (
			$sourceFile === null
			|| ! $this->isImageMimeType((string) ($sourceFile['mime_type'] ?? ''))
		) {
			$this->removeGeneratedThumbnails($itemId);
			return;
		}

		$this->generateVariantsFromFile($itemId, (int) $sourceFile['id']);
	}

	/**
	 * Generate enabled variants from an existing item_files source record.
	 * Failures never invalidate the source file or its database record.
	 */
	private function generateVariantsFromFile(int $itemId, int $sourceFileId): void
	{
		$sourceFile = $this->fileModel->find($sourceFileId);
		if ($sourceFile === null) {
			return;
		}

		$existingGenerated = $this->fileModel
			->where('item_id', $itemId)
			->where('kind', 'thumbnail')
			->findAll();
		foreach ($existingGenerated as $existing) {
			$metadata = ItemFileModel::decodeMetadata($existing['metadata'] ?? null);
			if (($metadata['source'] ?? null) === 'generated' && (int) ($metadata['source_file_id'] ?? 0) === $sourceFileId) {
				return;
			}
		}

		$disk = null;
		$sourceTemporaryPath = null;
		$temporaryDirectory = null;
		$storedObjects = [];
		$insertedIds = [];

		try {
			$diskName = (string) ($sourceFile['disk'] ?: $this->storageManager->defaultDiskName());
			$disk = $this->storageManager->disk($diskName);
			$source = $this->createLocalSource($disk, (string) $sourceFile['path']);
			$sourcePath = $source['path'];
			$sourceTemporaryPath = $source['temporary'] ? $sourcePath : null;

			$temporaryDirectory = sys_get_temp_dir()
				. DIRECTORY_SEPARATOR . 'emun-image-variants-'
				. bin2hex(random_bytes(8));
			if (! mkdir($temporaryDirectory, 0700) && ! is_dir($temporaryDirectory)) {
				throw new RuntimeException('Unable to create temporary image directory.');
			}

			$variants = $this->thumbnailGenerator->generate($sourcePath, $temporaryDirectory);
			$createdAt = date('Y-m-d H:i:s');
			$relativeDirectory = trim(dirname((string) $sourceFile['path']), '/.');

			foreach ($variants as $variant => $generated) {
				$generatedPath = (string) $generated['full_path'];
				$checksum = hash_file('sha256', $generatedPath);
				if (! is_string($checksum)) {
					throw new RuntimeException('Unable to calculate generated image checksum.');
				}

				$variantPath = $relativeDirectory . '/thumbnails/' . $generated['stored_name'];
				$stream = fopen($generatedPath, 'rb');
				if ($stream === false) {
					throw new RuntimeException('Unable to open generated image variant.');
				}

				try {
					$disk->writeStream(
						$variantPath,
						$stream,
						[
							'visibility'  => Visibility::PRIVATE,
							'CacheControl' => 'public, max-age=31536000, immutable',
						]
					);

					$storedObjects[] = $variantPath;
				} finally {
					if (is_resource($stream)) {
						fclose($stream);
					}
				}

				$metadata = [
					'source'         => 'generated',
					'variant'        => (string) $variant,
					'source_file_id' => $sourceFileId,
					'width'          => (int) $generated['width'],
					'height'         => (int) $generated['height'],
					'format'         => $generated['extension'] === 'jpg' ? 'jpeg' : $generated['extension'],
					'engine'         => (string) $generated['engine'],
				];

				$id = $this->fileModel->insert([
					'item_id'       => $itemId,
					'kind'          => 'thumbnail',
					'original_name' => (string) $sourceFile['original_name'],
					'stored_name'   => (string) $generated['stored_name'],
					'is_primary'    => false,
					'access'        => 'public',
					'disk'          => $diskName,
					'path'          => $variantPath,
					'mime_type'     => (string) $generated['mime_type'],
					'extension'     => (string) $generated['extension'],
					'file_size'     => $disk->fileSize($variantPath),
					'checksum'      => $checksum,
					'created_at'    => $createdAt,
					'metadata'      => json_encode($metadata, JSON_THROW_ON_ERROR),
				]);
				if ($id === false) {
					throw new RuntimeException('Failed to save generated image variant.');
				}
				$insertedIds[] = (int) $id;
			}

			// An empty result is intentional when every variant is disabled.
			$this->removeGeneratedThumbnails($itemId, $insertedIds);
		} catch (Throwable $e) {
			foreach ($insertedIds as $id) {
				$this->fileModel->delete($id);
			}
			foreach ($storedObjects as $path) {
				try { if ($disk !== null) $disk->delete($path); } catch (Throwable) {}
			}
			log_message('warning', 'Image variant generation failed for item {itemId}: {message}', [
				'itemId' => $itemId,
				'message' => $e->getMessage(),
			]);
		} finally {
			if ($sourceTemporaryPath !== null && is_file($sourceTemporaryPath)) @unlink($sourceTemporaryPath);
			if ($temporaryDirectory !== null && is_dir($temporaryDirectory)) $this->removeTemporaryDirectory($temporaryDirectory);
		}
	}

	/**
	 * Find the current manual thumbnail.
	 */
	private function findManualThumbnail(int $itemId): ?array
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
	 * Delete generated thumbnails only.
	 *
	 * @param int|array<int, int>|null $exceptIds Keep these records.
	 */
	private function removeGeneratedThumbnails(
		int $itemId,
		int|array|null $exceptIds = null
	): void {
		$exceptIds = is_array($exceptIds) ? array_map('intval', $exceptIds) : ($exceptIds === null ? [] : [(int) $exceptIds]);
		$files = $this->fileModel
			->where('item_id', $itemId)
			->where('kind', 'thumbnail')
			->findAll();

		$generated = [];

		foreach ($files as $file) {
			if (in_array((int) $file['id'], $exceptIds, true)) {
				continue;
			}

			$metadata = ItemFileModel::decodeMetadata(
				$file['metadata'] ?? null
			);

			if (($metadata['source'] ?? null) === 'generated') {
				$generated[] = $file;
			}
		}

		$this->deleteRecordsAndFiles($generated);
	}

	/**
	 * Remove previous files of one kind, except the new record.
	 */
	private function removePreviousFiles(
		int $itemId,
		string $kind,
		int $exceptId
	): void {
		$files = $this->fileModel
			->where('item_id', $itemId)
			->where('kind', $kind)
			->where('id !=', $exceptId)
			->findAll();

		$this->deleteRecordsAndFiles($files);
	}

	/**
	 * Attach an existing manual thumbnail to another item.
	 *
	 * No physical file is copied. The new item_files record points to the
	 * same (disk, path) object as the source record.
	 *
	 * @return array{file_id:int, thumbnail_sync_failed:bool}
	 */
	public function attachManualThumbnail(
		int $itemId,
		int $sourceFileId
	): array {
		$db = db_connect();

		if (! $db->transBegin()) {
			throw new RuntimeException(
				'Unable to begin media attachment transaction.'
			);
		}

		try {
			// Lock the source row so a concurrent delete cannot remove
			// the object between validation and insert.
			$lockClause = $db->DBDriver === 'SQLite3'
				? ''
				: ' FOR UPDATE';

				$builder = $db->table('item_files')
					->where('id', $sourceFileId);

				$sql = $builder->getCompiledSelect() . $lockClause;

				$query = $db->query($sql);

				if ($query === false) {
					throw new RuntimeException(
						'Unable to retrieve the selected media.'
					);
				}

				$source = $query->getRowArray();

				if ($source === null) {
					throw new RuntimeException(
						'The selected media is no longer available.'
					);
				}

			$sourceMetadata = ItemFileModel::decodeMetadata(
				$source['metadata'] ?? null
			);

			if (
				$source['kind'] !== 'thumbnail'
				|| ($sourceMetadata['source'] ?? null) !== 'manual'
				|| ! $this->isImageMimeType((string) $source['mime_type'])
				|| ! is_string($source['disk'] ?? null)
				|| trim($source['disk']) === ''
				|| ! is_string($source['path'] ?? null)
				|| trim($source['path']) === ''
			) {
				throw new RuntimeException(
					'The selected file cannot be used as a thumbnail.'
				);
			}

			$existing = $this->fileModel
				->where('item_id', $itemId)
				->where('kind', 'thumbnail')
				->where('disk', $source['disk'])
				->where('path', $source['path'])
				->first();

			if ($existing !== null) {
				$fileId = (int) $existing['id'];
			} else {
				$insertedId = $this->fileModel->insert([
					'item_id'       => $itemId,
					'kind'          => 'thumbnail',
					'original_name' => $source['original_name'],
					'stored_name'   => $source['stored_name'],
					'is_primary'    => false,
					'disk'          => $source['disk'],
					'path'          => $source['path'],
					'mime_type'     => $source['mime_type'],
					'extension'     => $source['extension'],
					'file_size'     => $source['file_size'],
					'checksum'      => $source['checksum'],
					'created_at'    => date('Y-m-d H:i:s'),
					'metadata'      => $source['metadata'],
				]);

				if ($insertedId === false) {
					throw new RuntimeException(
						'Failed to save file record: '
						. json_encode($this->fileModel->errors())
					);
				}

				$fileId = (int) $insertedId;
			}

			if ($db->transStatus() === false) {
				throw new RuntimeException(
					'Media attachment transaction failed.'
				);
			}

			if (! $db->transCommit()) {
				throw new RuntimeException(
					'Unable to commit media attachment transaction.'
				);
			}
		} catch (Throwable $e) {
			$db->transRollback();

			throw $e;
		}

		// Manual thumbnail replaces all existing thumbnails of the item.
		// Run this for both new and already-existing relations so repeated
		// selections converge to the same single-cover state.
		$this->removePreviousFiles($itemId, 'thumbnail', $fileId);

		return [
			'file_id'               => $fileId,
			'thumbnail_sync_failed' => ! $this->refreshThumbnail($itemId),
		];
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

		// Preview caches are keyed by source file record ID and are not shared.
		$previewService = new ItemImagePreviewService($this->storageManager);
		foreach ($records as $record) {
			try {
				$previewService->deleteForSource($record['id'], $record['disk']);
			} catch (Throwable $e) {
				log_message('warning', 'Failed to delete image preview cache for file {fileId}: {message}', [
					'fileId' => $record['id'],
					'message' => $e->getMessage(),
				]);
			}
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

		// If a removed thumbnail object is still referenced elsewhere,
		// recalculate its S3 visibility using the remaining public references.
		foreach ($records as $record) {
			if (($record['kind'] ?? '') !== 'thumbnail') {
				continue;
			}

			$key = ItemFileModel::objectKey($record['disk'], $record['path']);
			if (! isset($stillReferenced[$key]) || $record['disk'] !== 's3') {
				continue;
			}

			try {
				$disk = $this->storageManager->disk('s3');
				if ($disk->publicUrl($record['path']) === null) {
					throw new RuntimeException('S3_PUBLIC_URL is required for public S3 thumbnails.');
				}
				$disk->setVisibility(
					$record['path'],
					$this->fileModel->hasPublicThumbnailReference('s3', $record['path'])
						? Visibility::PUBLIC
						: Visibility::PRIVATE
				);
			} catch (Throwable $e) {
				log_message('error', 'Failed to reconcile shared thumbnail visibility for {path}: {message}', [
					'path' => $record['path'],
					'message' => $e->getMessage(),
				]);
			}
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
	 * Stage a remote source file locally for GD processing.
	 *
	 * @return array{path:string, temporary:bool}
	 */
	private function createLocalSource(
		StorageInterface $disk,
		string $path
	): array {
		$localPath = $disk->localPath($path);

		if ($localPath !== null) {
			return [
				'path'      => $localPath,
				'temporary' => false,
			];
		}

		$temporaryPath = tempnam(
			sys_get_temp_dir(),
			'emun-source-'
		);

		if ($temporaryPath === false) {
			throw new RuntimeException(
				'Unable to create temporary source file.'
			);
		}

		$input = null;
		$output = null;

		try {
			$input = $disk->readStream($path);

			if (! is_resource($input)) {
				throw new RuntimeException(
					'Unable to read source file stream.'
				);
			}

			$output = fopen($temporaryPath, 'wb');

			if ($output === false) {
				throw new RuntimeException(
					'Unable to open temporary source file.'
				);
			}

			$copied = stream_copy_to_stream($input, $output);

			if ($copied === false || $copied < 1) {
				throw new RuntimeException(
					'Unable to copy source file to temporary storage.'
				);
			}

			return [
				'path'      => $temporaryPath,
				'temporary' => true,
			];
		} catch (Throwable $e) {
			@unlink($temporaryPath);

			throw $e;
		} finally {
			if (is_resource($input)) {
				fclose($input);
			}

			if (is_resource($output)) {
				fclose($output);
			}
		}
	}

	/**
	 * Remove temporary files.
	 */
	private function removeTemporaryDirectory(string $directory): void
	{
		$files = glob(
			rtrim($directory, DIRECTORY_SEPARATOR)
			. DIRECTORY_SEPARATOR
			. '*'
		);

		if (is_array($files)) {
			foreach ($files as $file) {
				if (is_file($file) || is_link($file)) {
					@unlink($file);
				}
			}
		}

		@rmdir($directory);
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
	 * Rebuild generated thumbnail when no manual thumbnail exists.
	 */
	public function refreshThumbnail(int $itemId): bool
	{
		if (! $this->isPublicItem($itemId)) {
			// Responsive public variants are unnecessary for draft/private items.
			$this->removeGeneratedThumbnails($itemId);
			return $this->thumbnailSynchronizer->sync($itemId);
		}

		$manual = $this->findManualThumbnail($itemId);
		if ($manual !== null) {
			$this->generateVariantsFromFile($itemId, (int) $manual['id']);
		} else {
			$this->generatePrimaryOriginalThumbnail($itemId);
		}

		return $this->thumbnailSynchronizer->sync($itemId);
	}

	/**
	 * Whether an item is eligible for public responsive thumbnails.
	 */
	private function isPublicItem(int $itemId): bool
	{
		$item = (new ItemModel())->find($itemId);
		if ($item === null || ($item['status'] ?? '') !== 'published' || empty($item['collection_id'])) {
			return false;
		}

		return (new CollectionModel())
			->where('id', (int) $item['collection_id'])
			->where('visibility', 'public')
			->first() !== null;
	}

	/**
	 * Remove manual thumbnail and restore generated thumbnail if possible.
	 */
	public function removeManualCover(int $itemId): bool
	{
		$files = $this->fileModel
			->where('item_id', $itemId)
			->where('kind', 'thumbnail')
			->findAll();

		$manualFiles = [];

		foreach ($files as $file) {
			$metadata = ItemFileModel::decodeMetadata(
				$file['metadata'] ?? null
			);

			if (($metadata['source'] ?? null) === 'manual') {
				$manualFiles[] = $file;
			}
		}

		$this->deleteRecordsAndFiles($manualFiles);

		return $this->refreshThumbnail($itemId);
	}

	/**
	 * Delete a file record and its physical file.
	 *
	 * Removing an original or thumbnail refreshes the preferred thumbnail.
	 *
	 * @return array{
	 *     deleted:bool,
	 *     thumbnail_sync_failed:bool
	 * }
	 */
	public function deleteFile(int $fileId): array
	{
		$file = $this->fileModel->find($fileId);

		if ($file === null) {
			return [
				'deleted' => false,
				'thumbnail_sync_failed' => false,
			];
		}

		$itemId = (int) $file['item_id'];
		$kind = (string) $file['kind'];

		$this->deleteRecordsAndFiles([$file]);

		$thumbnailSyncFailed = false;

		if (in_array($kind, ['original', 'thumbnail'], true)) {
			$thumbnailSyncFailed = ! $this->refreshThumbnail($itemId);
		}

		return [
			'deleted' => true,
			'thumbnail_sync_failed' => $thumbnailSyncFailed,
		];
	}

	/**
	 * Update file kind and primary status.
	 *
	 * When a file becomes a thumbnail, it is treated as a manual thumbnail.
	 */

	/**
	 * @return array{
	 *     updated:bool,
	 *     thumbnail_sync_failed:bool
	 * }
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
		if (! in_array(
			$newKind,
			['original', 'thumbnail', 'attachment'],
			true
		)) {
			throw new RuntimeException('Invalid file kind.');
		}

		$file = $this->fileModel->find($fileId);

		if ($file === null) {
			return [
				'updated' => false,
				'thumbnail_sync_failed' => false,
			];
		}

		$oldKind = (string) $file['kind'];
		$itemId = (int) $file['item_id'];

		// Only original files can be marked as primary.
		$isPrimary = $newKind === 'original' && $isPrimary;

		if (
			$newKind === 'thumbnail'
			&& ! $this->isImageMimeType((string) $file['mime_type'])
		) {
			throw new RuntimeException(
				'Thumbnails must be JPEG, PNG, or WebP.'
			);
		}

		$metadata = ItemFileModel::decodeMetadata(
			$file['metadata'] ?? null
		);

		if ($newKind === 'thumbnail') {
			$metadata['source'] = 'manual';
			$isPrimary = false;
		} else {
			unset($metadata['source']);
		}

		$db = db_connect();

		if (! $db->transBegin()) {
			throw new RuntimeException(
				'Unable to start file update transaction.'
			);
		}

		try {
			$newAccess = $newKind === 'thumbnail'
				? FileAccessService::ACCESS_PUBLIC
				: ($access ?? (string) ($file['access'] ?? FileAccessService::ACCESS_PUBLIC));

			$updated = $this->fileModel->update($fileId, [
				'kind'       => $newKind,
				'access'     => $newAccess,
				'is_primary' => $isPrimary,
				'metadata'   => $metadata !== []
					? json_encode($metadata, JSON_THROW_ON_ERROR)
					: null,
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

		$thumbnailSyncFailed = false;

		if ($newKind === 'thumbnail') {
			$this->removePreviousFiles(
				$itemId,
				'thumbnail',
				$fileId
			);
			$thumbnailSyncFailed = ! $this->refreshThumbnail($itemId);
		} elseif (
			$oldKind === 'thumbnail'
			|| $oldKind === 'original'
			|| $newKind === 'original'
		) {
			$thumbnailSyncFailed = ! $this->refreshThumbnail($itemId);
		}

		return [
			'updated' => true,
			'thumbnail_sync_failed' => $thumbnailSyncFailed,
		];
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