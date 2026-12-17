<?php

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use App\Libraries\Files\ContentDisposition;
use App\Libraries\Files\FileAccessService;
use App\Libraries\Files\ItemFileUploader;
use App\Libraries\Items\ItemPolicy;
use App\Libraries\Thumbnails\ThumbnailService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use App\Models\ItemCounterModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;
use DateTimeImmutable;
use League\Flysystem\FilesystemException;

class FileController extends BaseController
{

	private const MAX_BATCH_FILES = 20;

	protected ItemFileModel $fileModel;

	protected ItemModel $itemModel;

	protected ItemCounterModel $counterModel;

	protected ItemFileUploader $fileUploader;

	public function __construct()
	{
		$this->fileModel = new ItemFileModel();
		$this->itemModel = new ItemModel();
		$this->counterModel = new ItemCounterModel();
		$this->fileUploader = new ItemFileUploader();
	}

	/**
	 * Find an item accessible by the current user.
	 */
	private function findAccessibleItem(int $itemId): array
	{
		$item = $this->itemModel->find($itemId);

		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$user = auth()->user();

		if (
			! $user->can('files.manage.all')
			&& (
				! $user->can('files.manage.own')
				|| (int) $item['owner_id'] !== (int) auth()->id()
			)
		) {
			throw PageNotFoundException::forPageNotFound();
		}

		return $item;
	}

	/**
	 * Find a file whose parent item is accessible.
	 */
	private function findAccessibleFile(int $fileId): array
	{
		$file = $this->fileModel->find($fileId);

		if ($file === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$this->findAccessibleItem((int) $file['item_id']);

		return $file;
	}

	/**
	 * Redirect back when the item's files may not be modified by the
	 * current user (own scope on a locked item).
	 */
	private function denyIfLocked(int $itemId): ?RedirectResponse
	{
		$item = $this->itemModel->find($itemId);

		if ($item !== null && (new ItemPolicy())->canManageFiles($item)) {
			return null;
		}

		return redirect()
			->route('dashboard.files.index', [$itemId])
			->with('error', 'This item is locked. Files can only be changed by a manager.');
	}

	/**
	 * Return a 403 response when the current user may not open or modify
	 * this file, or null when access is allowed.
	 *
	 * @param array<string, mixed> $file
	 */
	private function denyUnlessAllowed(array $file): ?ResponseInterface
	{
		if ((new FileAccessService())->decideDashboard($file) === FileAccessService::ALLOW) {
			return null;
		}

		return $this->response
			->setStatusCode(403)
			->setBody('You do not have permission to access this file.');
	}

	/**
	 * Validation rules.
	 *
	 * @var array<string, mixed>
	 */
	protected array $rules = [
		'kind' => [
			'rules' => 'required|in_list[original,attachment,thumbnail]',
		],

		'file' => [
			'rules' => 'uploaded[file]|max_size[file,102400]',
		],

		'access' => [
			'rules' => 'permit_empty|in_list[public,authenticated,private]',
		],
	];

	/**
	 * Display files for an item.
	 */
	public function index(int $itemId)
	{
		$item = $this->findAccessibleItem($itemId);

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
		$item = $this->findAccessibleItem($itemId);

		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$locked = $this->denyIfLocked($itemId);

		if ($locked !== null) {
			return $locked;
		}

		return view('dashboard/files/create', [
			'title' => 'Upload File',
			'item'  => $item,
		]);
	}

	/**
	 * Store an uploaded file for an existing Item.
	 */
	public function store(int $itemId)
	{
		$item = $this->findAccessibleItem($itemId);

		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$locked = $this->denyIfLocked($itemId);

		if ($locked !== null) {
			return $locked;
		}

		if (! $this->validate($this->rules)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->validator->getErrors());
		}

		$uploadedFile = $this->request->getFile('file');
		$kind = $this->request->getPost('kind');

		if ($kind === 'thumbnail') {
			return $this->storeThumbnail($itemId, $uploadedFile);
		}

		try {
			$uploadResult = $this->fileUploader->upload(
				$itemId,
				$uploadedFile,
				$kind,
				(bool) $this->request->getPost('is_primary'),
				(string) ($this->request->getPost('access') ?: FileAccessService::ACCESS_PUBLIC)
			);
		} catch (\Throwable $e) {
			log_message(
				'error',
				'File upload failed for item {itemId}: {message}',
				[
					'itemId'  => $itemId,
					'message' => $e->getMessage(),
				]
			);

			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'file' => $e->getMessage(),
				]);
		}

		if ($uploadResult['thumbnail_failed']) {
			return redirect()
				->route('dashboard.files.index', [$itemId])
				->with(
					'warning',
					'File uploaded successfully, but the thumbnail could not be created. '
					. 'Please check the application log.'
				);
		}

		return redirect()
			->route('dashboard.files.index', [$itemId])
			->with('success', 'File uploaded successfully.');
	}

	/**
	 * Upload a manual thumbnail for an item (e.g. a PDF, document or archive).
	 *
	 * The file becomes a thumbnail asset, never an original or attachment;
	 * it replaces the item's current thumbnail. Changing the kind of an
	 * existing file to thumbnail is not possible (an original never becomes
	 * an asset).
	 */
	private function storeThumbnail(int $itemId, ?UploadedFile $uploadedFile): RedirectResponse
	{
		$access = (string) ($this->request->getPost('access') ?: FileAccessService::ACCESS_PUBLIC);

		try {
			if ($uploadedFile === null || ! $uploadedFile->isValid()) {
				throw new \RuntimeException('The uploaded file is not valid.');
			}

			(new ThumbnailService())->createFromUpload(
				$itemId,
				$uploadedFile->getTempName(),
				$this->thumbnailName($uploadedFile->getClientName()),
				(int) auth()->id(),
				$access
			);
		} catch (\Throwable $e) {
			log_message('error', 'Thumbnail upload failed for item {itemId}: {message}', [
				'itemId'  => $itemId,
				'message' => $e->getMessage(),
			]);

			return redirect()
				->back()
				->withInput()
				->with('errors', ['file' => $e->getMessage()]);
		}

		return redirect()
			->route('dashboard.files.index', [$itemId])
			->with('success', 'Thumbnail uploaded successfully.');
	}

	private function thumbnailName(string $name): string
	{
		$name = preg_replace('/[\x00-\x1F\x7F]+/u', '', basename(str_replace('\\', '/', $name))) ?? '';
		$name = mb_substr(trim($name), 0, 200);

		return $name !== '' ? $name : 'thumbnail';
	}

	/**
	 * Display the batch upload form.
	 */
	public function uploadBatch(): string
	{
		return view('dashboard/items/upload', [
			'title' => 'Upload Files',
		]);
	}

	/**
	 * Process multiple files independently.
	 */
	public function storeBatch()
	{
		$files = $this->request->getFileMultiple('files') ?? [];

		if ($files === []) {
			return redirect()
				->back()
				->with('errors', ['files' => 'Please select at least one file.']);
		}

		if (count($files) > self::MAX_BATCH_FILES) {
			return redirect()
				->back()
				->with('errors', [
					'files' => 'You can upload a maximum of 20 files per batch.',
				]);
		}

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

			$originalName = $this->sanitizeFilename(
				$file->getClientName()
			);

			try {
				$itemId = $this->createDraftFromUpload($file);

				$item = $this->itemModel->find($itemId);

				$results[] = [
					'success' => true,
					'name'    => $originalName,
					'item'    => $item,
				];
			} catch (\Throwable $e) {
				log_message(
					'error',
					'Draft upload failed for {filename}: {message}',
					[
						'filename' => $originalName,
						'message'  => $e->getMessage(),
					]
				);

				$results[] = [
					'success' => false,
					'name'    => $originalName,
					'message' => 'File could not be processed.',
				];
			}
		}

		return view('dashboard/items/upload-result', [
			'title'   => 'Upload Results',
			'results' => $results,
		]);
	}

	/**
	 * Create a Draft Item from an uploaded file.
	 *
	 * @throws \RuntimeException
	 */
	private function createDraftFromUpload(UploadedFile $file): int
	{
		$mimeType = $this->fileUploader->getMimeType($file);

		$originalName = $this->sanitizeFilename(
			$file->getClientName()
		);

		$title = pathinfo($originalName, PATHINFO_FILENAME);
		$title = preg_replace('/[\s_]+/u', ' ', $title) ?? '';
		$title = trim($title);

		if ($title === '') {
			$title = 'Untitled Item';
		}

		$title = mb_substr($title, 0, 500);

		$itemType = $this->resolveUploadedItemType($mimeType);

		$itemId = $this->itemModel->insert([
			'ulid'            => generate_ulid(),
			'collection_id'   => null,
			'created_by'      => (int) auth()->id(),
			'owner_id'        => (int) auth()->id(),
			'title'           => $title,
			'slug'            => $this->itemModel->generateUniqueSlug($title),
			'item_type'       => $itemType,
			'metadata_schema' => null,
			'metadata'        => null,
			'status'          => 'draft',
		]);

		if ($itemId === false) {
			throw new \RuntimeException(
				'Item creation failed: '
				. json_encode($this->itemModel->errors())
			);
		}

		$itemId = (int) $itemId;

		try {
			$this->fileUploader->upload(
				$itemId,
				$file,
				'original',
				true
			);
		} catch (\Throwable $e) {
			// Do not leave an empty Draft Item when its original upload fails.
			$this->itemModel->delete($itemId, true);

			throw $e;
		}

		return $itemId;
	}

	/**
	 * Determine a conservative Item Type from the detected MIME type.
	 */
	private function resolveUploadedItemType(string $mimeType): string
	{
		if (str_starts_with($mimeType, 'image/')) {
			return 'image';
		}

		if (str_starts_with($mimeType, 'audio/')) {
			return 'audio';
		}

		if (str_starts_with($mimeType, 'video/')) {
			return 'video';
		}

		if (
			$mimeType === 'text/csv'
			|| in_array($mimeType, [
				'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				'application/vnd.ms-excel',
				'application/vnd.oasis.opendocument.spreadsheet',
			], true)
		) {
			return 'dataset';
		}

		if (
			str_starts_with($mimeType, 'application/')
			|| str_starts_with($mimeType, 'text/')
		) {
			return 'document';
		}

		return 'document';
	}


	/**
	 * Show edit form.
	 */
	public function edit(int $id)
	{
		$file = $this->findAccessibleFile($id);

		if ($file === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$denied = $this->denyUnlessAllowed($file);

		if ($denied !== null) {
			return $denied;
		}

		$locked = $this->denyIfLocked((int) $file['item_id']);

		if ($locked !== null) {
			return $locked;
		}

		if (($file['kind'] ?? '') === 'thumbnail') {
			return redirect()
				->route('dashboard.files.index', [$file['item_id']])
				->with('error', 'A thumbnail is managed from the item form. Change or remove it there.');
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
		$file = $this->findAccessibleFile($id);

		$denied = $this->denyUnlessAllowed($file);

		if ($denied !== null) {
			return $denied;
		}

		$locked = $this->denyIfLocked((int) $file['item_id']);

		if ($locked !== null) {
			return $locked;
		}

		if (($file['kind'] ?? '') === 'thumbnail') {
			return redirect()
				->route('dashboard.files.index', [$file['item_id']])
				->with('error', 'A thumbnail is managed from the item form. Change or remove it there.');
		}

		$validationRules = [
			'kind' => [
				'rules' => 'required|in_list[original,attachment]',
			],
			'access' => [
				'rules' => 'permit_empty|in_list[public,authenticated,private]',
			],
		];

		if (! $this->validate($validationRules)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->validator->getErrors());
		}

		$newKind = (string) $this->request->getPost('kind');
		$isPrimary = (bool) $this->request->getPost('is_primary');

		try {
			$postedAccess = $this->request->getPost('access');

			$updateResult = $this->fileUploader->updateFileKind(
				$id,
				$newKind,
				$isPrimary,
				is_string($postedAccess) && $postedAccess !== '' ? $postedAccess : null
			);

			if (! $updateResult['updated']) {
				return redirect()
					->back()
					->with('error', 'File could not be updated.');
			}
		} catch (\Throwable $e) {
			log_message(
				'error',
				'File update failed for file {fileId}: {message}',
				[
					'fileId'  => $id,
					'message' => $e->getMessage(),
				]
			);

			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'kind' => $e->getMessage(),
				]);
		}

		return redirect()
			->route('dashboard.files.index', [$file['item_id']])
			->with('success', 'File updated successfully.');
	}

	/**
	 * View file.
	 */
	public function view(int $id)
	{
		$file = $this->findAccessibleFile($id);

		if ($file === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$denied = $this->denyUnlessAllowed($file);

		if ($denied !== null) {
			return $denied;
		}

		try {
			$diskName = ! empty($file['disk'])
				? $file['disk']
				: 'local';

			$disk = service('storage')->disk($diskName);
			$path = $file['path'];

			if (! $disk->exists($path)) {
				throw PageNotFoundException::forPageNotFound();
			}

			$filename = $this->sanitizeFilename(
				$file['original_name']
			);

			$inlineTypes = [
				'image/jpeg',
				'image/png',
				'image/gif',
				'image/webp',
				'application/pdf',
			];

			// Remote storage: use a temporary URL.
			$localPath = $disk->localPath($path);

			if ($localPath === null) {
				$mimeType = strtolower(
					$file['mime_type'] ?? 'application/octet-stream'
				);

				$disposition = in_array(
					$mimeType,
					$inlineTypes,
					true
				) ? 'inline' : 'attachment';

				$url = $disk->temporaryUrl(
					$path,
					new DateTimeImmutable('+5 minutes'),
					[
						'ResponseContentDisposition' => ContentDisposition::header($filename, $disposition),
						'ResponseContentType' => $mimeType,
					]
				);

				if ($url === null) {
					log_message(
						'error',
						'Unable to generate temporary view URL for file {fileId}.',
						['fileId' => $id]
					);

					return $this->response->setStatusCode(503);
				}

				return redirect()->to($url);
			}

			// Local storage: preserve the existing response behavior.
			if (! is_file($localPath) || ! is_readable($localPath)) {
				throw PageNotFoundException::forPageNotFound();
			}

			$mimeType = $this->detectMimeType($localPath)
				?? 'application/octet-stream';

			if (! in_array($mimeType, $inlineTypes, true)) {
				return $this->response
					->download($localPath, null)
					->setFileName($filename)
					->setHeader('X-Content-Type-Options', 'nosniff');
			}

			return $this->response
				->download($localPath, null)
				->setFileName($filename)
				->setContentType($mimeType, '')
				->inline()
				->setHeader('X-Content-Type-Options', 'nosniff');

		} catch (FilesystemException $e) {
			log_message(
				'error',
				'Unable to view stored file {fileId}: {message}',
				[
					'fileId'  => $id,
					'message' => $e->getMessage(),
				]
			);

			return $this->response->setStatusCode(503);
		}
	}

	/**
	 * Download file.
	 */
	public function download(int $id)
	{
		$file = $this->findAccessibleFile($id);

		if ($file === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$denied = $this->denyUnlessAllowed($file);

		if ($denied !== null) {
			return $denied;
		}

		try {
			$diskName = ! empty($file['disk'])
				? $file['disk']
				: 'local';

			$disk = service('storage')->disk($diskName);
			$path = $file['path'];

			if (! $disk->exists($path)) {
				throw PageNotFoundException::forPageNotFound();
			}

			$filename = $this->sanitizeFilename(
				$file['original_name']
			);

			$localPath = $disk->localPath($path);

			// Local storage.
			if ($localPath !== null) {
				if (! is_file($localPath) || ! is_readable($localPath)) {
					throw PageNotFoundException::forPageNotFound();
				}

				return $this->response
					->download($localPath, null)
					->setFileName($filename)
					->setHeader('X-Content-Type-Options', 'nosniff');
			}

			// Remote storage.
			$contentDisposition = ContentDisposition::header($filename);

			$url = $disk->temporaryUrl(
				$path,
				new DateTimeImmutable('+5 minutes'),
				[
					'ResponseContentDisposition' => $contentDisposition,
					'ResponseContentType' => $file['mime_type']
						?? 'application/octet-stream',
				]
			);

			if ($url === null) {
				log_message(
					'error',
					'Unable to generate temporary download URL for file {fileId}.',
					['fileId' => $id]
				);

				return $this->response->setStatusCode(503);
			}

			return redirect()->to($url);

		} catch (FilesystemException $e) {
			log_message(
				'error',
				'Unable to download stored file {fileId}: {message}',
				[
					'fileId'  => $id,
					'message' => $e->getMessage(),
				]
			);

			return $this->response->setStatusCode(503);
		}
	}


	/**
	 * Delete file.
	 */
	public function delete(int $id)
	{
		$file = $this->findAccessibleFile($id);

		if ($file === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$locked = $this->denyIfLocked((int) $file['item_id']);

		if ($locked !== null) {
			return $locked;
		}

		try {
			$deleteResult = $this->fileUploader->deleteFile($id);
		} catch (\Throwable $e) {
			log_message(
				'error',
				'File deletion failed for file {fileId}: {message}',
				[
					'fileId'  => $id,
					'message' => $e->getMessage(),
				]
			);

			return redirect()
				->back()
				->with('error', 'Failed to delete file.');
		}

		if (! $deleteResult['deleted']) {
			return redirect()
				->back()
				->with('error', 'Failed to delete file.');
		}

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
}
