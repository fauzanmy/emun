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
	private function resolveItemType(?string $type, string $fallback = 'general'): string
	{
		if ($type !== null && array_key_exists($type, $this->availableItemTypes)) {
			return $type;
		}

		if (array_key_exists($fallback, $this->availableItemTypes)) {
			return $fallback;
		}

		return 'general';
	}

	/**
	 * Keep only metadata fields allowed by the selected item type.
	 *
	 * @return array<string, mixed>
	 */
	private function collectMetadata(string $itemType): array
	{
		$config = config(ItemTypes::class);
		$submittedMetadata = $this->request->getPost('metadata') ?? [];

		if (! is_array($submittedMetadata)) {
			return [];
		}

		$fields = $config->schemas[$itemType] ?? [];
		$metadata = [];

		foreach ($fields as $field) {
			$value = $submittedMetadata[$field] ?? null;

			if ($value === null || $value === '') {
				continue;
			}

			$metadata[$field] = $value;
		}

		return $metadata;
	}


	// Index
	public function index(): string
	{
		$keyword      = trim((string) $this->request->getGet('q'));
		$collectionId = (int) $this->request->getGet('collection');
		$status       = trim((string) $this->request->getGet('status'));
		$sort         = trim((string) $this->request->getGet('sort'));
		$view         = trim((string) $this->request->getGet('view'));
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
			->join('collections', 'collections.id = items.collection_id');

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

		$metadata = $this->collectMetadata(
			$selectedSchema
		);

		$title = trim((string) $this->request->getPost('title'));

		$data = [
			'ulid'             => generate_ulid(),
			'collection_id'    => $this->request->getPost('collection_id'),
			'uploaded_by'      => auth()->id(),
			'title'            => $title,
			'slug'             => url_title($title, '-', true),
			'item_type'        => $this->request->getPost('item_type'),
			'item_date'        => $this->request->getPost('item_date'),
			'status'           => $this->request->getPost('status'),
			'creator'          => $this->request->getPost('creator'),
			'metadata_schema'  => $selectedSchema,
			'metadata'         => json_encode($metadata, JSON_UNESCAPED_UNICODE),
		];

		if (! $this->itemModel->insert($data)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->itemModel->errors());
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
				'collections.id = items.collection_id'
			)
			->find($id);

		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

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

		$metadata = $this->collectMetadata(
			$selectedSchema
		);

		$title = trim((string) $this->request->getPost('title'));

		$data = [
			'collection_id' => $this->request->getPost('collection_id'),
			'title'         => $title,
			'slug'          => url_title($title, '-', true),
			'item_type'     => $this->request->getPost('item_type'),
			'item_date'     => $this->request->getPost('item_date'),
			'status'        => $this->request->getPost('status'),
			'creator'       => $this->request->getPost('creator'),
			'metadata_schema' => $selectedSchema,
			'metadata'      => json_encode($metadata, JSON_UNESCAPED_UNICODE),
		];

		if (! $this->itemModel->update($id, $data)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->itemModel->errors());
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

			$model = new ItemModel();

			foreach ($itemIds as $id) {

				$model
					->withDeleted()
					->delete(
						$id,
						true
					);
			}

			$message = 'Items permanently deleted.';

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
		$model = new ItemModel();

		$item = $model->withDeleted()->find($id);

		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$model->withDeleted()->delete($id, true);

		return redirect()
			->back()
			->with(
				'success',
				'Item permanently deleted'
			);
	}

}
