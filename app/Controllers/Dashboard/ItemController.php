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
	$keyword = trim(
		(string) $this->request->getGet('q')
	);

	$collectionId = (int) $this->request->getGet('collection');

	$status = trim(
		(string) $this->request->getGet('status')
	);

	$sort = trim(
		(string) $this->request->getGet('sort')
	);

	$view = trim(
		(string) $this->request->getGet('view')
	);

	$isTrashView = $view === 'trash';

	

	$db = db_connect();

	$builder = $db->table('items')
		->select(
			'items.*, collections.name AS collection_name'
		)
		->join(
			'collections',
			'collections.id = items.collection_id'
		);

	/*
	|--------------------------------------------------------------------------
	| Trash / Active Filter
	|--------------------------------------------------------------------------
	*/

	if ($isTrashView) {

		$builder->where(
			'items.deleted_at IS NOT NULL',
			null,
			false
		);

	} else {

		$builder->where(
			'items.deleted_at IS NULL',
			null,
			false
		);
	}

	/*
	|--------------------------------------------------------------------------
	| Collection Filter
	|--------------------------------------------------------------------------
	*/

	if ($collectionId > 0) {

		$builder->where(
			'items.collection_id',
			$collectionId
		);
	}

	/*
	|--------------------------------------------------------------------------
	| Status Filter
	|--------------------------------------------------------------------------
	*/

	if (
		in_array(
			$status,
			[
				'draft',
				'published',
				'archived',
			],
			true
		)
	) {

		$builder->where(
			'items.status',
			$status
		);
	}

	/*
	|--------------------------------------------------------------------------
	| Search
	|--------------------------------------------------------------------------
	*/

	if ($keyword !== '') {

		$builder
			->groupStart()
				->like(
					'items.title',
					$keyword
				)
				->orLike(
					'items.creator',
					$keyword
				)
				->orLike(
					'collections.name',
					$keyword
				)
				->orLike(
					'items.metadata',
					$keyword
				)
			->groupEnd();
	}

	/*
	|--------------------------------------------------------------------------
	| Sorting
	|--------------------------------------------------------------------------
	*/

	switch ($sort) {

		case 'oldest':

			$builder->orderBy(
				'items.created_at',
				'ASC'
			);

			break;

		case 'title_asc':

			$builder->orderBy(
				'items.title',
				'ASC'
			);

			break;

		case 'title_desc':

			$builder->orderBy(
				'items.title',
				'DESC'
			);

			break;

		case 'date_desc':

			$builder->orderBy(
				'items.item_date',
				'DESC'
			);

			break;

		case 'date_asc':

			$builder->orderBy(
				'items.item_date',
				'ASC'
			);

			break;

		default:

			if ($isTrashView) {

				$builder->orderBy(
					'items.deleted_at',
					'DESC'
				);

			} else {

				$builder->orderBy(
					'items.created_at',
					'DESC'
				);
			}

			break;
	}

	/*
	|--------------------------------------------------------------------------
	| Counters
	|--------------------------------------------------------------------------
	*/

	$allCount = $db
		->table('items')
		->where(
			'deleted_at IS NULL',
			null,
			false
		)
		->countAllResults();

	$trashCount = $db
		->table('items')
		->where(
			'deleted_at IS NOT NULL',
			null,
			false
		)
		->countAllResults();

	/*
	|--------------------------------------------------------------------------
	| Manual Pagination
	|--------------------------------------------------------------------------
	*/

	$perPage = 20;

	$page = (int) (
		$this->request->getGet('page')
		?? 1
	);

	$page = max(
		1,
		$page
	);

	$total = $builder->countAllResults(false);

	$offset = ($page - 1) * $perPage;

	$items = $builder
		->limit(
			$perPage,
			$offset
		)
		->get()
		->getResultArray();

	$pager = service('pager');

	$query = array_filter([
		'view'       => $view ?: null,
		'collection' => $collectionId ?: null,
		'status'     => $status ?: null,
		'sort'       => $sort ?: null,
		'q'          => $keyword ?: null,
	]);

	$pager->makeLinks(
		$page,
		$perPage,
		$total
	);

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
		]
	);
}

	// Create
	public function create(): string
	{
		$config = config(ItemTypes::class);

		$selectedType = $this->resolveItemType(
			$this->request->getGet('type')
		);

		return view('dashboard/items/create', [
			'collections'      => $this->collectionModel->findAll(),
			'itemTypes'   	   => $this->availableItemTypes,
			'metadataFields'   => $config->schemas,
			'selectedType' 	   => $selectedType,
		]);
	}

	// Store
	public function store(): RedirectResponse
	{
		$selectedType = $this->resolveItemType(
			$this->request->getPost('item_type')
		);

		$metadata = $this->collectMetadata(
			$selectedType
		);

		$data = [
			'ulid'            	=> generate_ulid(),
			'collection_id'   	=> $this->request->getPost('collection_id'),
			'uploaded_by'     	=> auth()->id(),
			'title'           	=> $this->request->getPost('title'),
			'item_type'       	=> $selectedType,
			'item_date'       	=> $this->request->getPost('item_date'),
			'status'          	=> $this->request->getPost('status'),
			'creator'         	=> $this->request->getPost('creator'),
			'metadata'			=> json_encode($metadata, JSON_UNESCAPED_UNICODE),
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

		$selectedType = $this->resolveItemType(
			$selectedType,
			$item['item_type'] ?? 'general'
		);

		return view('dashboard/items/edit', [
			'item'				=> $item,
			'collections'		=> $this->collectionModel->findAll(),
			'itemTypes'			=> $this->availableItemTypes,
			'metadataFields'	=> $config->schemas,
			'selectedType'		=> $selectedType,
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

		$selectedType = $this->resolveItemType(
			$this->request->getPost('item_type'),
			$item['item_type'] ?? 'general'
		);

		$metadata = $this->collectMetadata(
			$selectedType
		);

		$data = [
			'collection_id'	=> $this->request->getPost('collection_id'),
			'title'        	=> $this->request->getPost('title'),
			'item_type'    	=> $selectedType,
			'item_date'    	=> $this->request->getPost('item_date'),
			'status'       	=> $this->request->getPost('status'),
			'creator'      	=> $this->request->getPost('creator'),
			'metadata'		=> json_encode($metadata, JSON_UNESCAPED_UNICODE),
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

			case 'publish':

				$this->itemModel
					->whereIn('id', $itemIds)
					->set([
						'status' => 'published',
					])
					->update();

				$message = 'Items published.';

				break;

			case 'archive':

				$this->itemModel
					->whereIn('id', $itemIds)
					->set([
						'status' => 'archived',
					])
					->update();

				$message = 'Items archived.';

				break;

			case 'delete':

				foreach ($itemIds as $id) {
					$this->itemModel->delete($id);
				}

				$message = 'Items deleted.';

				break;

			default:

				return redirect()
					->route('dashboard.items.index')
					->with(
						'error',
						'Invalid bulk action.'
					);
		}

		return redirect()
			->route('dashboard.items.index')
			->with(
				'success',
				$message
			);
	}

}
