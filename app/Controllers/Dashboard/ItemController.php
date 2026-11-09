<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;

use App\Models\ItemModel;
use App\Models\ItemFileModel;
use App\Models\ItemCounterModel;

use App\Models\CollectionModel;
use CodeIgniter\Exceptions\PageNotFoundException;

use CodeIgniter\HTTP\Files\UploadedFile;

use App\Libraries\ThumbnailGenerator;

use Config\ItemTypes;

class ItemController extends BaseController
{

	protected ItemModel $itemModel;
	protected CollectionModel $collectionModel;

	protected array $availableItemTypes = [
		'general'  => 'General',
		'document' => 'Document',
		'thesis'   => 'Thesis',
		'book'     => 'Book',
		'photo'    => 'Photo',
		'video'    => 'Video',
		'dataset'  => 'Dataset',
	];

	// Constructor
	public function __construct()
	{
		$this->itemModel = new ItemModel();
		$this->collectionModel = new CollectionModel();
	}

	// Resolve item Type
	private function resolveItemType(mixed $type, string $fallback = 'general'): string
	{
		if (is_string($type) && array_key_exists($type, $this->availableItemTypes)) {
			return $type;
		}

		if (array_key_exists($fallback, $this->availableItemTypes)) {
			return $fallback;
		}

		return 'general';
	}

	/**
	 * Read a POST field as a trimmed string. Non-string input becomes ''.
	 */
	private function postString(string $key): string
	{
		$value = $this->request->getPost($key);

		return is_string($value) ? trim($value) : '';
	}

	/**
	 * Return the posted collection ID only when that collection exists
	 * and is not soft-deleted.
	 */
	private function resolveCollectionId(): ?int
	{
		$value = $this->postString('collection_id');

		if ($value === '' || ! ctype_digit($value) || (int) $value < 1) {
			return null;
		}

		return $this->collectionModel->find((int) $value) !== null
			? (int) $value
			: null;
	}

	/**
	 * Permanently delete a trashed item together with its file records,
	 * counters, and physical files. Returns false if the item does not
	 * exist or is not in the trash.
	 */
	private function purgeItem(int $id): bool
	{
		$model = new ItemModel();

		$item = $model->withDeleted()->find($id);

		if ($item === null || $item['deleted_at'] === null) {
			return false;
		}

		$fileModel = new ItemFileModel();

		$paths = array_column(
			$fileModel->where('item_id', $id)->findAll(),
			'path'
		);

		$db = \Config\Database::connect();
		$db->transStart();

		$fileModel->where('item_id', $id)->delete();
		(new ItemCounterModel())->where('item_id', $id)->delete();
		$model->delete($id, true);

		$db->transComplete();

		if ($db->transStatus() === false) {
			return false;
		}

		// Remove physical files only after the database commit succeeded.
		foreach ($paths as $path) {
			$fullPath = WRITEPATH . 'uploads/' . $path;

			if (! is_file($fullPath)) {
				continue;
			}

			if (! @unlink($fullPath)) {
				log_message(
					'error',
					'Failed to permanently delete item file: {path} (item ID: {itemId})',
					[
						'path'   => $fullPath,
						'itemId' => $id,
					]
				);
			}
		}

		return true;
	}

	/**
	 * Collect validated metadata fields for the selected schema.
	 *
	 * @return array<string, string>
	 */
	private function collectMetadata(string $itemType): array
	{
		$config = config(ItemTypes::class);

		$submitted = $this->request->getPost('metadata') ?? [];

		if (! is_array($submitted)) {
			return [];
		}

		$fields = $config->schemas[$itemType] ?? [];
		$metadata = [];

		foreach ($fields as $field) {
			$value = $submitted[$field] ?? null;

			if ($value === null || $value === '') {
				continue;
			}

			if (! is_string($value)) {
				continue;
			}

			$value = trim($value);

			if ($value === '') {
				continue;
			}

			if (mb_strlen($value) > 2000) {
				continue;
			}

			$metadata[$field] = $value;
		}

		return $metadata;
	}

	/**
	 * Validate an optional manual cover upload.
	 */
	private function validateCover(): bool
	{
		$cover = $this->request->getFile('cover');

		if ($cover === null || $cover->getError() === UPLOAD_ERR_NO_FILE) {
			return true;
		}

		return $this->validate([
			'cover' => [
				'rules' => 'uploaded[cover]|is_image[cover]|mime_in[cover,image/jpeg,image/png,image/webp]|max_size[cover,10240]',
				'errors' => [
					'uploaded' => 'Please select a cover image.',
					'is_image' => 'The cover must be a valid image.',
					'mime_in'  => 'Cover must be JPEG, PNG, or WebP.',
					'max_size' => 'Cover image must not exceed 10 MB.',
				],
			],
		]);
	}

	/**
	 * Store a manual cover and replace previous manual covers.
	 */
	private function storeManualCover(
		int $itemId,
		UploadedFile $cover
	): bool {
		$mimeType = $cover->getMimeType();

		$extensions = [
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
		];

		if (! isset($extensions[$mimeType])) {
			return false;
		}

		$directory = 'repository/' . date('Y/m') . '/covers';

		$destination = WRITEPATH . 'uploads/' . $directory;

		if (
			! is_dir($destination)
			&& ! mkdir($destination, 0755, true)
			&& ! is_dir($destination)
		) {
			return false;
		}

		$storedName = bin2hex(random_bytes(16))
			. '.'
			. $extensions[$mimeType];

		try {
			$cover->move($destination, $storedName);

			$fullPath = $destination . '/' . $storedName;

			$fileModel = new ItemFileModel();

			$coverId = $fileModel->insert([
				'item_id'       => $itemId,
				'kind'          => 'preview',
				'original_name' => $cover->getClientName(),
				'stored_name'   => $storedName,
				'is_primary'    => false,
				'disk'          => 'local',
				'path'          => $directory . '/' . $storedName,
				'mime_type'     => $mimeType,
				'extension'     => $extensions[$mimeType],
				'file_size'     => filesize($fullPath),
				'checksum'      => hash_file('sha256', $fullPath),
			]);

			if ($coverId === false) {
				@unlink($fullPath);

				return false;
			}

			// Generate an optimized thumbnail for the manual cover.
			// Thumbnail failure must not invalidate the cover upload.
			$generatedPath = null;

			try {
				$thumbnailDirectory = $directory . '/thumbnails';

				$generated = (new ThumbnailGenerator())->generate(
					$fullPath,
					WRITEPATH . 'uploads/' . $thumbnailDirectory
				);

				if ($generated !== null) {
					$generatedPath = $generated['full_path'];

					$thumbnailId = $fileModel->insert([
						'item_id'       => $itemId,
						'kind'          => 'thumbnail',
						'original_name' => 'Cover Thumbnail - ' . $cover->getClientName(),
						'stored_name'   => $generated['stored_name'],
						'is_primary'    => false,
						'disk'          => 'local',
						'path'          => $thumbnailDirectory . '/' . $generated['stored_name'],
						'mime_type'     => $generated['mime_type'],
						'extension'     => $generated['extension'],
						'file_size'     => $generated['file_size'],
						'checksum'      => hash_file('sha256', $generatedPath),
					]);

					if ($thumbnailId === false) {
						@unlink($generatedPath);

						log_message(
							'warning',
							'Failed to save cover thumbnail record for item {itemId}.',
							['itemId' => $itemId]
						);
					}
				}
			} catch (\Throwable $e) {
				if ($generatedPath !== null && is_file($generatedPath)) {
					@unlink($generatedPath);
				}

				log_message(
					'warning',
					'Cover thumbnail generation failed for item {itemId}: {message}',
					[
						'itemId'  => $itemId,
						'message' => $e->getMessage(),
					]
				);
			}			

			// Remove previous manual covers only after the new one is saved.
			$oldCovers = $fileModel
				->where('item_id', $itemId)
				->where('kind', 'preview')
				->where('id !=', $coverId)
				->findAll();

			foreach ($oldCovers as $oldCover) {
				$oldPath = WRITEPATH . 'uploads/' . $oldCover['path'];

				$fileModel->delete($oldCover['id']);

				if (is_file($oldPath)) {
					@unlink($oldPath);
				}
			}

			// Remove previous generated cover thumbnails.
			$oldThumbnails = $fileModel
				->where('item_id', $itemId)
				->where('kind', 'thumbnail')
				->like('original_name', 'Cover Thumbnail -', 'after')
				->findAll();

			foreach ($oldThumbnails as $oldThumbnail) {
				$oldPath = WRITEPATH . 'uploads/' . $oldThumbnail['path'];

				$fileModel->delete($oldThumbnail['id']);

				if (is_file($oldPath)) {
					@unlink($oldPath);
				}
			}

			return true;

		} catch (\Throwable $e) {
			log_message(
				'error',
				'Manual cover upload failed for item {itemId}: {message}',
				[
					'itemId'  => $itemId,
					'message' => $e->getMessage(),
				]
			);

			return false;
		}
	}

	// Index
	public function index(): string
	{
		$getString = static function (mixed $value): string {
			return is_string($value) ? trim($value) : '';
		};

		$keyword      = $getString($this->request->getGet('q'));
		$collectionId = (int) $getString($this->request->getGet('collection'));
		$status       = $getString($this->request->getGet('status'));
		$sort         = $getString($this->request->getGet('sort'));
		$view         = $getString($this->request->getGet('view'));

		$isTrashView  = $view === 'trash';

		/*
		|--------------------------------------------------------------------------
		| Main Query — instance sendiri, tidak di-share
		|--------------------------------------------------------------------------
		*/

		$model = new ItemModel();

		if ($isTrashView) {
			$model->onlyDeleted();
		}

		$builder = $model
			->select('items.*, collections.name AS collection_name')
			->join(
				'collections',
				'collections.id = items.collection_id',
				'left'
			);

		/*
		|--------------------------------------------------------------------------
		| Collection Filter
		|--------------------------------------------------------------------------
		*/

		if ($collectionId > 0) {
			$builder->where('items.collection_id', $collectionId);
		}

		/*
		|--------------------------------------------------------------------------
		| Status Filter
		|--------------------------------------------------------------------------
		*/

		if (in_array($status, ['draft', 'published', 'archived'], true)) {
			$builder->where('items.status', $status);
		}

		/*
		|--------------------------------------------------------------------------
		| Search
		|--------------------------------------------------------------------------
		*/

		if ($keyword !== '') {
			$builder
				->groupStart()
					->like('items.title', $keyword)
					->orLike('items.creator', $keyword)
					->orLike('collections.name', $keyword)
					->orLike('items.metadata', $keyword)
				->groupEnd();
		}

		/*
		|--------------------------------------------------------------------------
		| Sorting
		|--------------------------------------------------------------------------
		*/

		switch ($sort) {
			case 'oldest':
				$builder->orderBy('items.created_at', 'ASC');
				break;

			case 'title_asc':
				$builder->orderBy('items.title', 'ASC');
				break;

			case 'title_desc':
				$builder->orderBy('items.title', 'DESC');
				break;

			case 'date_desc':
				$builder->orderBy('items.item_date', 'DESC');
				break;

			case 'date_asc':
				$builder->orderBy('items.item_date', 'ASC');
				break;

			default:
				$builder->orderBy(
					$isTrashView ? 'items.deleted_at' : 'items.created_at',
					'DESC'
				);
				break;
		}

		/*
		|--------------------------------------------------------------------------
		| Counters — new ItemModel() baru, TIDAK shared, TIDAK kena reset
		|--------------------------------------------------------------------------
		*/

		$allCount   = (new ItemModel())->countAllResults();
		$trashCount = (new ItemModel())->onlyDeleted()->countAllResults();

		/*
		|--------------------------------------------------------------------------
		| Paginate — $builder === $model, builder state masih utuh
		|--------------------------------------------------------------------------
		*/

		$items = $builder->paginate(20);
		$pager = $model->pager;

		return view('dashboard/items/index', [
			'items'        => $items,
			'pager'        => $pager,
			'keyword'      => $keyword,
			'collectionId' => $collectionId,
			'status'       => $status,
			'sort'         => $sort,
			'view'         => $view,
			'isTrashView'  => $isTrashView,
			'allCount'     => $allCount,
			'trashCount'   => $trashCount,
			'collections'  => $this->collectionModel->findAll(),
		]);
	}

	// Create
	public function create(): string
	{
		$config = config(ItemTypes::class);

		$selectedSchema = $this->resolveItemType(
			$this->request->getGet('schema')
		);

		return view('dashboard/items/create', [
			'collections'      => $this->collectionModel->findAll(),
			'itemTypes'   	   => $this->availableItemTypes,
			'metadataFields'   => $config->schemas,
			'selectedSchema' => $selectedSchema,
		]);
	}

	// Store
	public function store(): RedirectResponse
	{
		$selectedSchema = $this->resolveItemType(
			$this->request->getPost('metadata_schema')
		);

		if (! $this->validateCover()) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->validator->getErrors());
		}

		$collectionId = $this->resolveCollectionId();

		if ($collectionId === null) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'collection_id' => 'Please select a valid collection.',
				]);
		}

		$metadata = $this->collectMetadata(
			$selectedSchema
		);

		$title = $this->postString('title');

		$description = $this->postString('description');

		$itemDate = $this->postString('item_date');
		$creator  = $this->postString('creator');

		$data = [
			'ulid'             => generate_ulid(),
			'collection_id'    => $collectionId,
			'uploaded_by'      => auth()->id(),
			'title'            => $title,
			'description'	   => $description !== '' ? $description : null,
			'slug'             => $this->itemModel->generateUniqueSlug($title),
			'item_type'        => $this->postString('item_type'),
			'item_date'        => $itemDate !== '' ? $itemDate : null,
			'status'           => $this->postString('status'),
			'creator'          => $creator !== '' ? $creator : null,
			'metadata_schema'  => $selectedSchema,
			'metadata'         => json_encode($metadata, JSON_UNESCAPED_UNICODE),
		];

		if (! $this->itemModel->insert($data)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->itemModel->errors());
		}

		$itemId = (int) $this->itemModel->getInsertID();

		$cover = $this->request->getFile('cover');

		if (
			$cover !== null
			&& $cover->isValid()
			&& ! $this->storeManualCover($itemId, $cover)
		) {
			return redirect()
				->route('dashboard.items.edit', [$itemId])
				->with('warning', 'Item created, but cover upload failed.');
		}		

		return redirect()
			->route('dashboard.items.index')
			->with('success', 'Item created.');
	}

	// Edit
	public function edit(int $id): string
	{
		$item = $this->itemModel->find($id);

		$config = config(ItemTypes::class);

		if (! $item) {
			throw PageNotFoundException::forPageNotFound();
		}

		$selectedType = $this->request->getGet('type');

		$selectedSchema = $this->resolveItemType(
			$this->request->getGet('schema'),
			$item['metadata_schema'] ?? ($item['item_type'] ?? 'general')
		);

		return view('dashboard/items/edit', [
			'item'				=> $item,
			'collections'		=> $this->collectionModel->findAll(),
			'itemTypes'			=> $this->availableItemTypes,
			'metadataFields'	=> $config->schemas,
			'selectedSchema' 	=> $selectedSchema,
		]);
	}

	// Show
	public function show(int $id): string
	{
		$item = $this->itemModel
			->select('items.*, collections.name AS collection_name')
			->join(
				'collections',
				'collections.id = items.collection_id',
				'left'
			)
			->find($id);

		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$fileModel = new ItemFileModel();

		$manualCover = $fileModel
			->where('item_id', $id)
			->where('kind', 'preview')
			->orderBy('id', 'DESC')
			->first();

		$fileModel = new ItemFileModel();

		$files = $fileModel
			->where('item_id', $id)
			->orderBy('id', 'DESC')
			->findAll();

		$counterModel = new ItemCounterModel();
		$counter = $counterModel->find($id) ?? [
			'view_count'     => 0,
			'download_count' => 0,
			'like_count'     => 0,
		];

		return view('dashboard/items/show', [
			'item'    => $item,
			'files'   => $files,
			'counter' => $counter,
			'manualCover' => $manualCover,
		]);
	}

	// Update
	public function update(int $id): RedirectResponse
	{
		$item = $this->itemModel->find($id);

		if (! $item) {
			throw PageNotFoundException::forPageNotFound();
		}

		$selectedSchema = $this->resolveItemType(
			$this->request->getPost('metadata_schema')
		);

		if (! $this->validateCover()) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->validator->getErrors());
		}

		$collectionValue = $this->postString('collection_id');
		$collectionId    = $this->resolveCollectionId();
		$status          = $this->postString('status');

		// Reject an invalid non-empty Collection value.
		if ($collectionValue !== '' && $collectionId === null) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'collection_id' => 'Please select a valid collection.',
				]);
		}

		// Only Draft items may be saved without a Collection.
		if ($status !== 'draft' && $collectionId === null) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'collection_id' => 'A valid collection is required.',
				]);
		}

		$metadata = $this->collectMetadata(
			$selectedSchema
		);

		$title = $this->postString('title');

		$description = $this->postString('description');

		$itemDate = $this->postString('item_date');
		$creator  = $this->postString('creator');

		$data = [
			'collection_id' => $collectionId,
			'title'         => $title,
			'description'   => $description !== '' ? $description : null,
			'slug'          => $this->itemModel->generateUniqueSlug($title, $id),
			'item_type'     => $this->postString('item_type'),
			'item_date'     => $itemDate !== '' ? $itemDate : null,
			'status' 	    => $status,
			'creator'       => $creator !== '' ? $creator : null,
			'metadata_schema' => $selectedSchema,
			'metadata'      => json_encode($metadata, JSON_UNESCAPED_UNICODE),
		];

		if (! $this->itemModel->update($id, $data)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->itemModel->errors());
		}

		$cover = $this->request->getFile('cover');

		if ($cover !== null && $cover->isValid()) {
			if (! $this->storeManualCover($id, $cover)) {
				return redirect()
					->back()
					->with('warning', 'Item updated, but cover replacement failed.');
			}
		} elseif ($this->request->getPost('remove_cover') === '1') {
			$fileModel = new ItemFileModel();

			$oldCovers = $fileModel
				->where('item_id', $id)
				->where('kind', 'preview')
				->findAll();

			foreach ($oldCovers as $oldCover) {
				$oldPath = WRITEPATH . 'uploads/' . $oldCover['path'];

				$fileModel->delete($oldCover['id']);

				if (is_file($oldPath)) {
					@unlink($oldPath);
				}
			}
		}

		return redirect()
			->route('dashboard.items.index')
			->with('success', 'Item updated.');
	}

	// Delete
	public function delete(int $id): RedirectResponse
	{
		if (! $this->itemModel->delete($id)) {
			return redirect()
				->route('dashboard.items.index')
				->with('error', 'Failed to delete item.');
		}

		return redirect()
		->route('dashboard.items.index')
		->with('success', 'Item deleted.');
	}

	// restore
	public function restore(int $id): RedirectResponse
	{
		$model = new ItemModel();

		$item = $model
			->withDeleted()
			->find($id);

		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$model
			->protect(false)
			->update(
				$id,
				[
					'deleted_at' => null,
				]
			);

		return redirect()
			->back()
			->with(
				'success',
				'Item restored.'
			);
	}

	// Bulk
	public function bulk(): RedirectResponse
	{
		$action = (string) $this->request->getPost('action');

		$itemIds = $this->request->getPost('items');

		if (! is_array($itemIds) || $itemIds === []) {

			return redirect()
				->route('dashboard.items.index')
				->with(
					'error',
					'No items selected.'
				);
		}

		$itemIds = array_map(
			'intval',
			$itemIds
		);

		switch ($action) {

			// Restore selected items
			case 'restore':

			$model = new ItemModel();

			foreach ($itemIds as $id) {

				$model
					->protect(false)
					->update(
						$id,
						[
							'deleted_at' => null,
						]
					);
			}

			$message = 'Items restored.';

			break;
		
			// Publish selected items
			case 'publish':

				$this->itemModel
					->whereIn('id', $itemIds)
					->set([
						'status' => 'published',
					])
					->update();

				$message = 'Items published.';

				break;

			
			// Archive selected items
			case 'archive':

				$this->itemModel
					->whereIn('id', $itemIds)
					->set([
						'status' => 'archived',
					])
					->update();

				$message = 'Items archived.';

				break;
			
			// Move selected items to trash
			case 'delete':

				foreach ($itemIds as $id) {
					$this->itemModel->delete($id);
				}

				$message = 'Items deleted.';

				break;

			// Permanently delete selected items
			case 'force_delete':

				$deleted = 0;

				foreach ($itemIds as $id) {
					if ($this->purgeItem($id)) {
						$deleted++;
					}
				}

				$message = $deleted . ' item(s) permanently deleted.';

				break;

			// Restore selected items from trash
			default:

				return redirect()
					->route('dashboard.items.index')
					->with(
						'error',
						'Invalid bulk action.'
					);
		}

		return redirect()
			->back()
			->with(
				'success',
				$message
			);
	}

	// Force Delete
	public function forceDelete(int $id): RedirectResponse
	{
		if (! $this->purgeItem($id)) {
			return redirect()
				->back()
				->with('error', 'Item not found in trash.');
		}

		return redirect()
			->back()
			->with('success', 'Item permanently deleted.');
	}

}
