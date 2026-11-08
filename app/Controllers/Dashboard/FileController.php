<?php

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use App\Libraries\ThumbnailGenerator;
use App\Models\ItemCounterModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class FileController extends BaseController
{
	private const ALLOWED_UPLOAD_MIME_TYPES = [
		'image/jpeg',
		'image/png',
		'image/gif',
		'image/webp',
		'application/pdf',
		'application/zip',
		'text/plain',
		'audio/mpeg',
		'audio/ogg',
		'audio/wav',
		'video/mp4',
		'video/webm',

		// Microsoft Office (modern)
		'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		'application/vnd.openxmlformats-officedocument.presentationml.presentation',

		// Microsoft Office (legacy)
		'application/msword',
		'application/vnd.ms-excel',
		'application/vnd.ms-powerpoint',

		// LibreOffice / OpenDocument
		'application/vnd.oasis.opendocument.text',
		'application/vnd.oasis.opendocument.spreadsheet',
		'application/vnd.oasis.opendocument.presentation',

		// Other document formats
		'application/rtf',
		'text/rtf',
		'text/csv',
	];

	/**
	 * Kinds served as images on the public site must be real raster images.
	 */
	private const IMAGE_ONLY_KINDS = ['preview', 'thumbnail'];

	private const IMAGE_MIME_TYPES = [
		'image/jpeg',
		'image/png',
		'image/webp',
	];

	protected ItemFileModel $fileModel;

	protected ItemModel $itemModel;

	protected ItemCounterModel $counterModel;

	public function __construct()
	{
		$this->fileModel = new ItemFileModel();
		$this->itemModel = new ItemModel();
		$this->counterModel = new ItemCounterModel();
	}

	/**
	 * Validation rules.
	 *
	 * @var array<string, mixed>
	 */
	protected array $rules = [
		'kind' => [
			'rules' => 'required|in_list[original,preview,thumbnail,attachment]',
		],

		'file' => [
			'rules' => 'uploaded[file]|max_size[file,102400]',
		],
	];

	/**
	 * Display files for an item.
	 */
	public function index(int $itemId)
	{
		$item = $this->itemModel->find($itemId);

		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$files = $this->fileModel
			->where('item_id', $itemId)
			->orderBy('id', 'DESC')
			->findAll();

		return view('dashboard/files/index', [
			'title' => 'Files',
			'item'  => $item,
			'files' => $files,
		]);
	}

	/**
	 * Show upload form.
	 */
	public function create(int $itemId)
	{
		$item = $this->itemModel->find($itemId);

		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		return view('dashboard/files/create', [
			'title' => 'Upload File',
			'item'  => $item,
		]);
	}

	/**
	 * Store uploaded file.
	 */
	public function store(int $itemId)
	{
		$item = $this->itemModel->find($itemId);

		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		if (! $this->validate($this->rules)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->validator->getErrors());
		}

		$uploadedFile = $this->request->getFile('file');

		$mimeType = $this->detectMimeType($uploadedFile->getTempName());

		if (
			$mimeType === null
			|| ! in_array($mimeType, self::ALLOWED_UPLOAD_MIME_TYPES, true)
		) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'file' => 'This file type is not allowed.',
				]);
		}

		if ($uploadedFile->getSize() <= 0) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'file' => 'Empty files are not allowed.',
				]);
		}

		if (
			in_array($this->request->getPost('kind'), self::IMAGE_ONLY_KINDS, true)
			&& ! in_array($mimeType, self::IMAGE_MIME_TYPES, true)
		) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'file' => 'Preview and thumbnail files must be JPEG, PNG, or WebP images.',
				]);
		}

		$originalName = $this->sanitizeFilename(
			$uploadedFile->getClientName()
		);

		$extension = $this->extensionForMimeType($mimeType);
		$fileSize  = $uploadedFile->getSize();

		$storedName   = bin2hex(random_bytes(16)) . '.' . $extension;
		$kind         = $this->request->getPost('kind');

		$directory = 'repository/' . date('Y/m');

		$uploadedFile->move(
			WRITEPATH . 'uploads/' . $directory,
			$storedName
		);

		$fullPath = WRITEPATH . 'uploads/' . $directory . '/' . $storedName;

		$fileId = $this->fileModel->insert([
			'item_id'       => $itemId,
			'kind'          => $kind,
			'original_name' => $originalName,
			'stored_name'   => $storedName,
			'is_primary'    => (bool) $this->request->getPost('is_primary'),
			'disk'          => 'local',
			'path'          => $directory . '/' . $storedName,
			'mime_type'     => $mimeType,
			'extension'     => $extension,
			'file_size'     => $fileSize,
			'checksum'      => hash_file('sha256', $fullPath),
		]);

		if ($fileId === false) {
			@unlink($fullPath);

			return redirect()
				->back()
				->withInput()
				->with('errors', $this->fileModel->errors() ?: [
					'file' => 'Failed to save file.',
				]);
		}

		// Generate an automatic thumbnail for the selected original image.
		if ($kind === 'original') {
			$generatedPath = null;

			try {
				// Select the source deterministically:
				// primary original first, then the lowest file ID.
				$sourceFile = $this->fileModel
					->where('item_id', $itemId)
					->where('kind', 'original')
					->orderBy('is_primary', 'DESC')
					->orderBy('id', 'ASC')
					->first();

				if ($sourceFile !== null) {
					$sourcePath = WRITEPATH . 'uploads/' . $sourceFile['path'];

					$thumbnailDirectory = $directory . '/thumbnails';

					$generated = (new ThumbnailGenerator())->generate(
						$sourcePath,
						WRITEPATH . 'uploads/' . $thumbnailDirectory
					);

					if ($generated !== null) {
						$generatedPath = $generated['full_path'];

						$thumbnailPath = $thumbnailDirectory
							. '/'
							. $generated['stored_name'];

						$thumbnailId = $this->fileModel->insert([
							'item_id'       => $itemId,
							'kind'          => 'thumbnail',
							'original_name' => 'Thumbnail - ' . $sourceFile['original_name'],
							'stored_name'   => $generated['stored_name'],
							'is_primary'    => false,
							'disk'          => 'local',
							'path'          => $thumbnailPath,
							'mime_type'     => $generated['mime_type'],
							'extension'     => $generated['extension'],
							'file_size'     => $generated['file_size'],
							'checksum'      => hash_file('sha256', $generatedPath),
						]);

						if ($thumbnailId !== false) {
							// Replace previous automatic thumbnail records only
							// after the new thumbnail has been saved successfully.
							$oldThumbnails = $this->fileModel
								->where('item_id', $itemId)
								->where('kind', 'thumbnail')
								->like('original_name', 'Thumbnail -', 'after')
								->where('id !=', $thumbnailId)
								->findAll();

							foreach ($oldThumbnails as $oldThumbnail) {
								$oldPath = WRITEPATH . 'uploads/' . $oldThumbnail['path'];

								$this->fileModel->delete($oldThumbnail['id']);

								if (is_file($oldPath)) {
									@unlink($oldPath);
								}
							}
						} else {
							// Keep the original upload successful if thumbnail
							// database insertion fails.
							@unlink($generatedPath);
						}
					}
				}
			} catch (\Throwable $e) {
				// Thumbnail generation is optional. Never fail the original upload.
				if ($generatedPath !== null && is_file($generatedPath)) {
					@unlink($generatedPath);
				}

				log_message(
					'warning',
					'Thumbnail generation failed for item {itemId}: {message}',
					[
						'itemId'  => $itemId,
						'message' => $e->getMessage(),
					]
				);
			}
		}

		return redirect()
			->route('dashboard.files.index', [$itemId])
			->with('success', 'File uploaded successfully.');
	}


	/**
	 * Show edit form.
	 */
	public function edit(int $id)
	{
		$file = $this->fileModel->find($id);

		if ($file === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		return view('dashboard/files/edit', [
			'title' => 'Edit File',
			'file'  => $file,
		]);
	}

	/**
	 * Update file metadata.
	 */
	public function update(int $id)
	{
		$file = $this->fileModel->find($id);

		if ($file === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$validationRules = [
			'kind' => [
				'rules' => 'required|in_list[original,preview,thumbnail,attachment]',
			],
		];

		if (! $this->validate($validationRules)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->validator->getErrors());
		}

		$newKind = $this->request->getPost('kind');

		if (
			in_array($newKind, self::IMAGE_ONLY_KINDS, true)
			&& ! in_array($file['mime_type'], self::IMAGE_MIME_TYPES, true)
		) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'kind' => 'Only JPEG, PNG, or WebP images can be used as preview or thumbnail.',
				]);
		}

		$this->fileModel->update($id, [
			'kind'       => $newKind,
			'is_primary' => (bool) $this->request->getPost('is_primary'),
		]);

		return redirect()
			->route('dashboard.files.index', [$file['item_id']])
			->with('success', 'File updated successfully.');
	}

	/**
	 * View file.
	 */
	public function view(int $id)
	{
		$file = $this->fileModel->find($id);

		if ($file === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$fullPath = WRITEPATH . 'uploads/' . $file['path'];

		if (! is_file($fullPath)) {
			throw PageNotFoundException::forPageNotFound();
		}

		$mimeType = $this->detectMimeType($fullPath)
			?? 'application/octet-stream';

		$filename = $this->sanitizeFilename(
			$file['original_name']
		);

		// Only allow safe raster images and PDF to be displayed inline.
		$inlineTypes = [
			'image/jpeg',
			'image/png',
			'image/gif',
			'image/webp',
			'application/pdf',
		];

		$this->counterModel->incrementView(
			(int) $file['item_id']
		);

		if (! in_array($mimeType, $inlineTypes, true)) {
			return $this->response
				->download($fullPath, null)
				->setFileName($filename)
				->setHeader('X-Content-Type-Options', 'nosniff');
		}

		return $this->response
			->setHeader('Content-Type', $mimeType)
			->setHeader(
				'Content-Disposition',
				$this->contentDisposition($filename, 'inline')
			)
			->setHeader('X-Content-Type-Options', 'nosniff')
			->setBody(file_get_contents($fullPath));
	}

	/**
	 * Download file.
	 */
	public function download(int $id)
	{
		$file = $this->fileModel->find($id);

		if ($file === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$fullPath = WRITEPATH . 'uploads/' . $file['path'];

		if (! is_file($fullPath)) {
			throw PageNotFoundException::forPageNotFound();
		}

		$this->counterModel->incrementDownload(
			(int) $file['item_id']
		);

		$filename = $this->sanitizeFilename(
			$file['original_name']
		);

		return $this->response
			->download($fullPath, null)
			->setFileName($filename)
			->setHeader('X-Content-Type-Options', 'nosniff');

	}

	/**
	 * Delete file.
	 */
	public function delete(int $id)
	{
		$file = $this->fileModel->find($id);

		if ($file === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$fullPath = WRITEPATH . 'uploads/' . $file['path'];

		if (is_file($fullPath)) {
			unlink($fullPath);
		}

		$this->fileModel->delete($id);

		return redirect()
			->route('dashboard.files.index', [$file['item_id']])
			->with('success', 'File deleted successfully.');
	}

	/**
	 * Detect MIME type from actual file content.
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
	 * Get a safe extension from detected MIME type.
	 */
	private function extensionForMimeType(string $mimeType): string
	{
		$extensions = [
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
			'application/pdf' => 'pdf',
			'application/zip' => 'zip',
			'text/plain' => 'txt',
			'audio/mpeg' => 'mp3',
			'audio/ogg'  => 'ogg',
			'audio/wav'  => 'wav',
			'video/mp4'  => 'mp4',
			'video/webm' => 'webm',
			// Microsoft Office
			'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
			'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
			'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',

			'application/msword' => 'doc',
			'application/vnd.ms-excel' => 'xls',
			'application/vnd.ms-powerpoint' => 'ppt',

			// LibreOffice / OpenDocument
			'application/vnd.oasis.opendocument.text' => 'odt',
			'application/vnd.oasis.opendocument.spreadsheet' => 'ods',
			'application/vnd.oasis.opendocument.presentation' => 'odp',

			// Other document formats
			'application/rtf' => 'rtf',
			'text/rtf' => 'rtf',
			'text/csv' => 'csv',
		];

		return $extensions[$mimeType] ?? 'bin';
	}

	/**
	 * Sanitize a filename for storage and HTTP headers.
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
	 * Build a safe Content-Disposition header.
	 */
	private function contentDisposition(
		string $filename,
		string $disposition
	): string {
		$asciiFilename = preg_replace(
			'/[^\x20-\x7E]/',
			'_',
			$filename
		) ?? 'file';

		$asciiFilename = str_replace(
			['\\', '"'],
			'_',
			$asciiFilename
		);

		return $disposition
			. '; filename="'
			. $asciiFilename
			. '"; filename*=UTF-8\'\''
			. rawurlencode($filename);
	}
}
