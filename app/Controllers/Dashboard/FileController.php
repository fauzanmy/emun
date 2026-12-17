<?php

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use App\Libraries\Files\FileAccessService;
use App\Libraries\Files\ItemFileUploader;
use App\Libraries\Files\StoredFileResponder;
use App\Libraries\Items\ItemDraftFromUpload;
use App\Libraries\Items\ItemPolicy;
use App\Libraries\Thumbnails\ThumbnailService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;

class FileController extends BaseController
{
	private const MAX_BATCH_FILES = 20;

	protected ItemFileModel $fileModel;

	protected ItemModel $itemModel;

	protected ItemFileUploader $fileUploader;

	protected ItemPolicy $policy;

	protected FileAccessService $fileAccess;

	public function __construct()
	{
		$this->fileModel    = new ItemFileModel();
		$this->itemModel    = new ItemModel();
		$this->fileUploader = new ItemFileUploader();
		$this->policy       = new ItemPolicy();
		$this->fileAccess   = new FileAccessService();
	}

	/**
	 * Find an item whose files the current user may manage (lock aside),
	 * or end in a 404.
	 *
	 * @return array<string, mixed>
	 */
	private function findAccessibleItem(int $itemId): array
	{
		$item = $this->itemModel->find($itemId);

		if ($item === null || ! $this->policy->canManageFiles($item, true)) {
			throw PageNotFoundException::forPageNotFound();
		}

		return $item;
	}

	/**
	 * Find a file whose item is accessible, or end in a 404.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The file and its item.
	 */
	private function findAccessibleFile(int $fileId): array
	{
		$file = $this->fileModel->find($fileId);

		if ($file === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		return [$file, $this->findAccessibleItem((int) $file['item_id'])];
	}

	/**
	 * Redirect back when the item's files may not be modified by the
	 * current user (own scope on a locked item).
	 *
	 * @param array<string, mixed> $item
	 */
	private function denyIfLocked(array $item): ?RedirectResponse
	{
		if ($this->policy->canManageFiles($item)) {
			return null;
		}

		return redirect()
			->route('dashboard.files.index', [$item['id']])
			->with('error', 'This item is locked. Files can only be changed by a manager.');
	}

	/**
	 * Edit and update refuse, in this order: a private file without
	 * private access (403), a locked item, a thumbnail row.
	 *
	 * @param array<string, mixed> $file
	 * @param array<string, mixed> $item
	 */
	private function denyFileChange(array $file, array $item): ?ResponseInterface
	{
		$denied = $this->denyUnlessAllowed($this->fileAccess->decideDashboard($file))
			?? $this->denyIfLocked($item);

		if ($denied !== null || ($file['kind'] ?? '') !== ThumbnailService::KIND) {
			return $denied;
		}

		return redirect()
			->route('dashboard.files.index', [$file['item_id']])
			->with('error', 'A thumbnail is managed from the item form. Change or remove it there.');
	}

	/**
	 * Return a 403 response unless the FileAccessService decision allows
	 * the request, or null when it does.
	 */
	private function denyUnlessAllowed(string $decision): ?ResponseInterface
	{
		if ($decision === FileAccessService::ALLOW) {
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

		return $this->denyIfLocked($item) ?? view('dashboard/files/create', [
			'title' => 'Upload File',
			'item'  => $item,
		]);
	}

	/**
	 * Store an uploaded file for an existing Item.
	 */
	public function store(int $itemId)
	{
		$locked = $this->denyIfLocked($this->findAccessibleItem($itemId));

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
		$kind         = $this->request->getPost('kind');
		$access       = (string) ($this->request->getPost('access') ?: FileAccessService::ACCESS_PUBLIC);

		if ($kind === ThumbnailService::KIND) {
			return $this->storeThumbnail($itemId, $uploadedFile, $access);
		}

		try {
			$uploadResult = $this->fileUploader->upload(
				$itemId,
				$uploadedFile,
				$kind,
				(bool) $this->request->getPost('is_primary'),
				$access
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
	private function storeThumbnail(int $itemId, ?UploadedFile $uploadedFile, string $access): RedirectResponse
	{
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

		$results = (new ItemDraftFromUpload($this->itemModel, $this->fileUploader))
			->createAll($files, (int) auth()->id());

		return view('dashboard/items/upload-result', [
			'title'   => 'Upload Results',
			'results' => $results,
		]);
	}

	/**
	 * Show edit form.
	 */
	public function edit(int $id)
	{
		[$file, $item] = $this->findAccessibleFile($id);

		return $this->denyFileChange($file, $item) ?? view('dashboard/files/edit', [
			'title' => 'Edit File',
			'file'  => $file,
		]);
	}

	/**
	 * Update file metadata.
	 */
	public function update(int $id)
	{
		[$file, $item] = $this->findAccessibleFile($id);

		$denied = $this->denyFileChange($file, $item);

		if ($denied !== null) {
			return $denied;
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
	 * View file: inline when the browser can show it, otherwise download.
	 */
	public function view(int $id)
	{
		[$file] = $this->findAccessibleFile($id);

		return $this->denyUnlessAllowed($this->fileAccess->decideDashboard($file))
			?? (new StoredFileResponder())->view($file, $this->response);
	}

	/**
	 * Download file.
	 */
	public function download(int $id)
	{
		[$file] = $this->findAccessibleFile($id);

		return $this->denyUnlessAllowed($this->fileAccess->decideDashboard($file))
			?? (new StoredFileResponder())->download($file, $this->response);
	}

	/**
	 * Delete file.
	 */
	public function delete(int $id)
	{
		[$file, $item] = $this->findAccessibleFile($id);

		$denied = $this->denyUnlessAllowed($this->fileAccess->decideDashboardDelete($file, $item))
			?? $this->denyIfLocked($item);

		if ($denied !== null) {
			return $denied;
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
}
