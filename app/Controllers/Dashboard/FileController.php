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

		$originalName = $uploadedFile->getClientName();
		$mimeType     = $uploadedFile->getClientMimeType();
		$extension    = $uploadedFile->getClientExtension();
		$fileSize     = $uploadedFile->getSize();
		$storedName   = $uploadedFile->getRandomName();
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

		// Generate an automatic thumbnail for the selected original image.
		if ($kind === 'original' && $fileId !== false) {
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

		$this->fileModel->update($id, [
			'kind'       => $this->request->getPost('kind'),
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

		$this->counterModel->incrementView(
			(int) $file['item_id']
		);

		return $this->response
			->setHeader(
				'Content-Type',
				$file['mime_type']
			)
			->setHeader(
				'Content-Disposition',
				'inline; filename="' .
				$file['original_name'] .
				'"'
			)
			->setBody(
				file_get_contents($fullPath)
			);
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

		return $this->response
			->download($fullPath, null)
			->setFileName($file['original_name']);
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
}
