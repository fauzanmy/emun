<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\ItemFileModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use RuntimeException;
use Throwable;
use App\Libraries\Storage\StorageManager;
use App\Libraries\Storage\StorageInterface;

class ItemFileUploader
{
	private const MAX_FILE_SIZE = 104857600; // 100 MiB

	/**
	 * MIME types accepted by Emun.
	 *
	 * The extension and storage category are determined from the detected
	 * MIME type, never from the client-supplied filename.
	 */
	private const MIME_TYPES = [
		// Images
		'image/jpeg' => ['extension' => 'jpg', 'category' => 'images'],
		'image/png'  => ['extension' => 'png', 'category' => 'images'],
		'image/gif'  => ['extension' => 'gif', 'category' => 'images'],
		'image/webp' => ['extension' => 'webp', 'category' => 'images'],

		// PDF
		'application/pdf' => ['extension' => 'pdf', 'category' => 'pdf'],

		// Archives
		'application/zip' => ['extension' => 'zip', 'category' => 'archives'],

		// Documents
		'text/plain' => ['extension' => 'txt', 'category' => 'documents'],
		'text/csv'   => ['extension' => 'csv', 'category' => 'documents'],
		'application/rtf' => ['extension' => 'rtf', 'category' => 'documents'],
		'text/rtf'        => ['extension' => 'rtf', 'category' => 'documents'],

		'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
			=> ['extension' => 'docx', 'category' => 'documents'],
		'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
			=> ['extension' => 'xlsx', 'category' => 'documents'],
		'application/vnd.openxmlformats-officedocument.presentationml.presentation'
			=> ['extension' => 'pptx', 'category' => 'documents'],

		'application/msword' => ['extension' => 'doc', 'category' => 'documents'],
		'application/vnd.ms-excel' => ['extension' => 'xls', 'category' => 'documents'],
		'application/vnd.ms-powerpoint' => ['extension' => 'ppt', 'category' => 'documents'],

		'application/vnd.oasis.opendocument.text'
			=> ['extension' => 'odt', 'category' => 'documents'],
		'application/vnd.oasis.opendocument.spreadsheet'
			=> ['extension' => 'ods', 'category' => 'documents'],
		'application/vnd.oasis.opendocument.presentation'
			=> ['extension' => 'odp', 'category' => 'documents'],

		// Audio
		'audio/mpeg' => ['extension' => 'mp3', 'category' => 'other'],
		'audio/ogg'  => ['extension' => 'ogg', 'category' => 'other'],
		'audio/wav'  => ['extension' => 'wav', 'category' => 'other'],

		// Video
		'video/mp4'  => ['extension' => 'mp4', 'category' => 'other'],
		'video/webm' => ['extension' => 'webm', 'category' => 'other'],
	];

	private const IMAGE_MIME_TYPES = [
		'image/jpeg',
		'image/png',
		'image/webp',
	];

	private ItemFileModel $fileModel;

	private ThumbnailGenerator $thumbnailGenerator;

	private StorageManager $storageManager;

	public function __construct(?StorageManager $storageManager = null)
	{
		$this->fileModel = new ItemFileModel();
		$this->storageManager = $storageManager ?? service('storage');
		$this->thumbnailGenerator = new ThumbnailGenerator();
	}

	/**
	 * Process and store one uploaded file.
	 *
	 * Supported kinds:
	 * - original
	 * - preview
	 * - attachment
	 *
	 * Thumbnail records are generated automatically for supported images.
	 *
	 * @return array{file_id: int, path: string, mime_type: string, extension: string}
	 */

	public function upload(
		int $itemId,
		UploadedFile $file,
		string $kind,
		bool $isPrimary = false
	): array {
		if (! in_array($kind, ['original', 'preview', 'attachment'], true)) {
			throw new RuntimeException('Invalid file kind.');
		}

		$mimeType = $this->getMimeType($file);

		if (
			$kind === 'preview'
			&& ! in_array($mimeType, self::IMAGE_MIME_TYPES, true)
		) {
			throw new RuntimeException(
				'Cover images must be JPEG, PNG, or WebP.'
			);
		}

		$fileInfo = self::MIME_TYPES[$mimeType];
		$extension = $fileInfo['extension'];
		$category = $fileInfo['category'];

		$originalName = $this->sanitizeFilename($file->getClientName());

		$diskName = $this->storageManager->defaultDiskName();
		$disk = $this->storageManager->disk($diskName);

		$datePath = date('Y/m');
		$relativeDirectory = $category . '/' . $datePath;

		$storedName = bin2hex(random_bytes(16)) . '.' . $extension;
		$relativePath = $relativeDirectory . '/' . $storedName;

		$temporaryPath = $file->getTempName();

		$fileId = null;
		$stored = false;

		try {
			// Calculate checksum directly from the temporary upload file.
			// hash_file() reads incrementally and does not load the whole
			// file into PHP memory.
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
				$disk->writeStream($relativePath, $stream);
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
				'disk'          => $diskName,
				'path'          => $relativePath,
				'mime_type'     => $mimeType,
				'extension'     => $extension,
				'file_size'     => $storedSize,
				'checksum'      => $checksum,
			]);

			if ($insertedId === false) {
				throw new RuntimeException(
					'Failed to save file record: '
					. json_encode($this->fileModel->errors())
				);
			}

			$fileId = (int) $insertedId;

			// A newly uploaded cover replaces the previous manual cover.
			if ($kind === 'preview') {
				$this->removePreviousFiles(
					$itemId,
					'preview',
					$fileId
				);

				// Remove the previous cover thumbnail even if the new
				// thumbnail cannot be generated.
				$this->removePreviousThumbnails(
					$itemId,
					'Cover Thumbnail - ',
					0
				);
			}

			// Generate thumbnails only for supported raster formats.
			// GIF is deliberately excluded to avoid flattening animation.
			if (in_array($mimeType, self::IMAGE_MIME_TYPES, true)) {
				if ($kind === 'preview') {
					$this->generateThumbnail(
						$itemId,
						$originalName,
						$diskName,
						$relativePath,
						'Cover Thumbnail - '
					);
				} elseif ($kind === 'original') {
					$this->generatePrimaryOriginalThumbnail($itemId);
				}
			}

			return [
				'file_id'   => $fileId,
				'path'      => $relativePath,
				'mime_type' => $mimeType,
				'extension' => $extension,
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
	 * Generate a thumbnail for the current primary original file.
	 */
	private function generatePrimaryOriginalThumbnail(int $itemId): void
	{
		$sourceFile = $this->fileModel
			->where('item_id', $itemId)
			->where('kind', 'original')
			->orderBy('is_primary', 'DESC')
			->orderBy('id', 'ASC')
			->first();

		if ($sourceFile === null) {
			return;
		}

		if (! in_array($sourceFile['mime_type'], self::IMAGE_MIME_TYPES, true)) {
			return;
		}

		$this->generateThumbnail(
			$itemId,
			$sourceFile['original_name'],
			$sourceFile['disk'],
			$sourceFile['path'],
			'Thumbnail - '
		);
	}


	/**
	 * Generate and register a thumbnail.
	 *
	 * Thumbnail failure does not invalidate the source file.
	 */
	private function generateThumbnail(
		int $itemId,
		string $originalName,
		string $diskName,
		string $sourcePath,
		string $namePrefix
	): void {
		$disk = null;
		$sourceTemporaryPath = null;
		$thumbnailDirectory = null;
		$generatedPath = null;
		$thumbnailPath = null;
		$thumbnailStored = false;
		$thumbnailId = null;

		try {
			$disk = $this->storageManager->disk($diskName);

			// Obtain a local source path for GD.
			$source = $this->createLocalSource($disk, $sourcePath);

			$sourcePathForGd = $source['path'];
			$sourceTemporaryPath = $source['temporary']
				? $sourcePathForGd
				: null;

			$relativeDirectory = trim(dirname($sourcePath), '/.');

			$thumbnailDirectory = sys_get_temp_dir()
				. DIRECTORY_SEPARATOR
				. 'emun-thumbnails-'
				. bin2hex(random_bytes(8));

			if (
				! mkdir($thumbnailDirectory, 0700)
				&& ! is_dir($thumbnailDirectory)
			) {
				throw new RuntimeException(
					'Unable to create temporary thumbnail directory.'
				);
			}

			$generated = $this->thumbnailGenerator->generate(
				$sourcePathForGd,
				$thumbnailDirectory
			);

			if ($generated === null) {
				return;
			}

			$generatedPath = $generated['full_path'];

			$checksum = hash_file('sha256', $generatedPath);

			if (! is_string($checksum)) {
				throw new RuntimeException(
					'Unable to calculate thumbnail checksum.'
				);
			}

			$thumbnailRelativeDirectory = $relativeDirectory
				. '/thumbnails';

			$thumbnailPath = $thumbnailRelativeDirectory
				. '/'
				. $generated['stored_name'];

			$stream = fopen($generatedPath, 'rb');

			if ($stream === false) {
				throw new RuntimeException(
					'Unable to open generated thumbnail.'
				);
			}

			try {
				$disk->writeStream($thumbnailPath, $stream);
				$thumbnailStored = true;
			} finally {
				if (is_resource($stream)) {
					fclose($stream);
				}
			}

			$thumbnailSize = $disk->fileSize($thumbnailPath);

			$insertedId = $this->fileModel->insert([
				'item_id'       => $itemId,
				'kind'          => 'thumbnail',
				'original_name' => $namePrefix . $originalName,
				'stored_name'   => $generated['stored_name'],
				'is_primary'    => false,
				'disk'          => $diskName,
				'path'          => $thumbnailPath,
				'mime_type'     => $generated['mime_type'],
				'extension'     => $generated['extension'],
				'file_size'     => $thumbnailSize,
				'checksum'      => $checksum,
			]);

			if ($insertedId === false) {
				throw new RuntimeException(
					'Failed to save thumbnail record: '
					. json_encode($this->fileModel->errors())
				);
			}

			$thumbnailId = (int) $insertedId;

			// Replace previous thumbnails only after the new thumbnail
			// has been stored and its database record has been created.
			$this->removePreviousThumbnails(
				$itemId,
				$namePrefix,
				$thumbnailId
			);

		} catch (Throwable $e) {
			if ($thumbnailId !== null) {
				$this->fileModel->delete($thumbnailId);
			}

			if ($thumbnailStored && $disk !== null && $thumbnailPath !== null) {
				try {
					$disk->delete($thumbnailPath);
				} catch (Throwable $cleanupException) {
					log_message(
						'error',
						'Failed to clean up thumbnail {path}: {message}',
						[
							'path'    => $thumbnailPath,
							'message' => $cleanupException->getMessage(),
						]
					);
				}
			}

			log_message(
				'warning',
				'Thumbnail generation failed for item {itemId}: {message}',
				[
					'itemId'  => $itemId,
					'message' => $e->getMessage(),
				]
			);
		} finally {
			if (
				$sourceTemporaryPath !== null
				&& is_file($sourceTemporaryPath)
			) {
				@unlink($sourceTemporaryPath);
			}

			if ($thumbnailDirectory !== null && is_dir($thumbnailDirectory)) {
				$this->removeTemporaryDirectory($thumbnailDirectory);
			}
		}
	}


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

	private function removePreviousThumbnails(
		int $itemId,
		string $namePrefix,
		int $exceptId
	): void {
		$files = $this->fileModel
			->where('item_id', $itemId)
			->where('kind', 'thumbnail')
			->like('original_name', $namePrefix, 'after')
			->where('id !=', $exceptId)
			->findAll();

		$this->deleteRecordsAndFiles($files);
	}


	/**
	 * Delete database records transactionally, then remove physical files.
	 *
	 * Physical cleanup happens only after the database transaction commits.
	 *
	 * @param array<int, array<string, mixed>> $files
	 */
	private function deleteRecordsAndFiles(array $files): void
	{
		if ($files === []) {
			return;
		}

		// Collect and validate metadata before starting the transaction.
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

			// Avoid deleting the same record more than once.
			if (isset($seenIds[$id])) {
				continue;
			}

			$seenIds[$id] = true;

			$records[] = [
				'id'   => $id,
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
						'Failed to delete file record: '
						. $record['id']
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

		// Database deletion is committed. Physical cleanup is best-effort.
		foreach ($records as $record) {
			try {
				$disk = $this->storageManager->disk($record['disk']);

				$disk->delete($record['path']);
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
	 * Get a local filesystem path for image processing.
	 *
	 * Local disks can return their existing path. Remote disks are staged
	 * into a temporary file using streams.
	 *
	 * @return array{path: string, temporary: bool}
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

			if ($copied === false || $copied === 0) {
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
	 * Remove files generated inside a temporary directory.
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
	 * Check whether a MIME type can be used for preview or thumbnail files.
	 */
	public function isImageMimeType(string $mimeType): bool
	{
		return in_array($mimeType, self::IMAGE_MIME_TYPES, true);
	}


	/**
	 * Delete a file record and its physical file.
	 *
	 * Deleting a manual cover also removes its generated cover thumbnail.
	 */
	public function deleteFile(int $fileId): bool
	{
		$file = $this->fileModel->find($fileId);

		if ($file === null) {
			return false;
		}

		$files = [$file];

		if ($file['kind'] === 'preview') {
			$thumbnails = $this->fileModel
				->where('item_id', $file['item_id'])
				->where('kind', 'thumbnail')
				->like('original_name', 'Cover Thumbnail -', 'after')
				->findAll();

			$files = array_merge($files, $thumbnails);
		}

		$this->deleteRecordsAndFiles($files);

		return true;
	}


	/**
	 * Detect and validate the MIME type of an uploaded file.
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

		if (! is_file($temporaryPath) || ! is_readable($temporaryPath)) {
			throw new RuntimeException('Uploaded file is unavailable.');
		}

		$mimeType = $this->detectMimeType($temporaryPath);

		if ($mimeType === null || ! isset(self::MIME_TYPES[$mimeType])) {
			throw new RuntimeException('This file type is not allowed.');
		}

		return $mimeType;
	}

	/**
	 * Remove the current manual cover and its generated thumbnail.
	 */
	public function removeManualCover(int $itemId): void
	{
		$covers = $this->fileModel
			->where('item_id', $itemId)
			->where('kind', 'preview')
			->findAll();

		$thumbnails = $this->fileModel
			->where('item_id', $itemId)
			->where('kind', 'thumbnail')
			->like('original_name', 'Cover Thumbnail -', 'after')
			->findAll();

		$this->deleteRecordsAndFiles(
			array_merge($covers, $thumbnails)
		);
	}

}