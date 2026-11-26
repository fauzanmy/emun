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

use App\Libraries\ItemFileUploader;

use Config\ItemTypes;

use App\Libraries\Storage\StorageManager;
use Throwable;

use App\Libraries\ThumbnailVisibilitySynchronizer;

class ItemController extends BaseController
{

	protected ItemModel $itemModel;
	protected CollectionModel $collectionModel;

	protected ItemFileUploader $fileUploader;

	protected StorageManager $storageManager;

	protected array $availableItemTypes = [
		'general'  => 'General',
		'document' => 'Document',
		'thesis'   => 'Thesis',
		'book'     => 'Book',
		'photo'    => 'Photo',
		'video'    => 'Video',
		'dataset'  => 'Dataset',
	];

	/**
	 * @var \App\Libraries\ThumbnailVisibilitySynchronizer
	 */
	protected $thumbnailSynchronizer;

	// Constructor
	public function __construct()
	{
		$this->itemModel = new ItemModel();
		$this->collectionModel = new CollectionModel();
		$this->fileUploader = new ItemFileUploader();
		$this->storageManager = service('storage');

		$this->thumbnailSynchronizer = new ThumbnailVisibilitySynchronizer(
			$this->storageManager
		);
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
	 * Resolve item status while enforcing transition permissions.
	 *
	 * New items default to draft unless the user can publish them.
	 */
	private function resolveStatus(
		string $requestedStatus,
		?string $currentStatus = null
	): string {
		// Editing content without changing status does not require
		// publish/unpublish permission.
		if ($currentStatus !== null && $requestedStatus === $currentStatus) {
			return $currentStatus;
		}

		if ($requestedStatus === 'published') {
			$this->requirePermission('items.publish');
		} elseif (
			$currentStatus === 'published'
			|| $requestedStatus === 'archived'
		) {
			$this->requirePermission('items.unpublish');
		}

		// ItemModel validates the allowed status values.
		return $requestedStatus;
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
	 * Return all available Emun accounts as item owners.
	 *
	 * @return array<int, array{id: int, username: string}>
	 */
	private function getOwnerAccounts(): array
	{
		return db_connect()
			->table('users')
			->select('id, username')
			->orderBy('username', 'ASC')
			->get()
			->getResultArray();
	}

	/**
	 * Check whether the current user can assign items to other accounts.
	 */
	private function canAssignOwner(): bool
	{
		return auth()->user()->can('items.assign_owner');
	}

	/**
	 * Ensure the current user has the required permission.
	 */
	private function requirePermission(string $permission): void
	{
		if (! auth()->user()->can($permission)) {
			throw PageNotFoundException::forPageNotFound();
		}
	}

	/**
	 * Ensure the item belongs to the current user's accessible scope.
	 */
	private function assertItemAccess(array $item): void
	{
		$user = auth()->user();

		if ($user->can('items.view.all')) {
			return;
		}

		if (
			! $user->can('items.view.own')
			|| (int) $item['owner_id'] !== (int) auth()->id()
		) {
			throw PageNotFoundException::forPageNotFound();
		}
	}

	/**
	 * Resolve the item owner from an Author account or manual name.
	 *
	 * @return array{
	 *     owner_id: int|null,
	 *     creator: string|null
	 * }|array{
	 *     errors: array<string, string>
	 * }
	 */
	private function resolveOwnerData(): array
	{
		$ownerValue = $this->postString('owner_id');
		$creator    = $this->postString('creator');

		// Owner is linked to an Emun Author account.
		if ($ownerValue !== '') {
			if (! ctype_digit($ownerValue) || (int) $ownerValue < 1) {
				return [
					'errors' => [
						'owner_id' => 'Please select a valid Author account.',
					],
				];
			}

			$ownerId = (int) $ownerValue;

			$ownerExists = db_connect()
				->table('users')
				->where('id', $ownerId)
				->countAllResults() > 0;

			if (! $ownerExists) {
				return [
					'errors' => [
						'owner_id' => 'Selected owner account does not exist.',
					],
				];
			}

			return [
				'owner_id' => $ownerId,
				'creator'  => null,
			];
		}

		// Owner does not have an Emun account.
		if ($creator === '') {
			return [
				'errors' => [
					'creator' => 'Please enter the owner name.',
				],
			];
		}

		if (mb_strlen($creator) > 255) {
			return [
				'errors' => [
					'creator' => 'Owner name must not exceed 255 characters.',
				],
			];
		}

		return [
			'owner_id' => null,
			'creator'  => $creator,
		];
	}

	/**
	 * Permanently delete a trashed item together with its file records,
	 * counters, and physical files.
	 *
	 * Physical files are deleted through the configured storage disk,
	 * after the database transaction has committed.
	 */
	private function purgeItem(int $id): bool
	{
		if (! auth()->user()->can('items.force_delete')) {
			return false;
		}

		$model = new ItemModel();

		$item = $model
			->withDeleted()
			->find($id);

		if ($item === null || $item['deleted_at'] === null) {
			return false;
		}

		$this->assertItemAccess($item);

		$fileModel = new ItemFileModel();

		$files = $fileModel
			->where('item_id', $id)
			->findAll();

		// Collect storage metadata before deleting database records.
		$storedFiles = [];

		foreach ($files as $file) {
			$path = $file['path'] ?? null;

			if (! is_string($path) || trim($path) === '') {
				log_message(
					'error',
					'Invalid file path while purging item {itemId}.',
					['itemId' => $id]
				);

				continue;
			}

			// Legacy records without a disk value are assumed to use
			// the original local storage disk.
			$diskName = $file['disk'] ?? 'local';

			if (! is_string($diskName) || trim($diskName) === '') {
				$diskName = 'local';
			}

			$storedFiles[] = [
				'disk' => $diskName,
				'path' => $path,
			];
		}

		$db = \Config\Database::connect();

		if (! $db->transBegin()) {
			return false;
		}

		try {
			$fileModel->where('item_id', $id)->delete();

			(new ItemCounterModel())
				->where('item_id', $id)
				->delete();

			$model->delete($id, true);

			if ($db->transStatus() === false) {
				throw new \RuntimeException(
					'Database transaction failed while purging item.'
				);
			}

			if (! $db->transCommit()) {
				throw new \RuntimeException(
					'Unable to commit item purge transaction.'
				);
			}
		} catch (Throwable $e) {
			$db->transRollback();

			log_message(
				'error',
				'Failed to purge item {itemId}: {message}',
				[
					'itemId'  => $id,
					'message' => $e->getMessage(),
				]
			);

			return false;
		}

		// Database deletion succeeded. Remove physical objects afterward,
		// but only those no other item_files record references.
		try {
			$stillReferenced = $fileModel
				->findReferencedObjects($storedFiles);
		} catch (Throwable $e) {
			log_message(
				'error',
				'Reference check failed while purging item {itemId}; '
				. 'physical deletion skipped: {message}',
				[
					'itemId'  => $id,
					'message' => $e->getMessage(),
				]
			);

			return true;
		}

		$handled = [];

		foreach ($storedFiles as $file) {
			$key = ItemFileModel::objectKey($file['disk'], $file['path']);

			if (isset($stillReferenced[$key]) || isset($handled[$key])) {
				continue;
			}

			$handled[$key] = true;

			try {
				$disk = $this->storageManager->disk($file['disk']);

				$disk->delete($file['path']);
			} catch (Throwable $e) {
				log_message(
					'error',
					'Failed to delete file while purging item {itemId}. '
					. 'Disk: {disk}, Path: {path}, Error: {message}',
					[
						'itemId'  => $id,
						'disk'    => $file['disk'],
						'path'    => $file['path'],
						'message' => $e->getMessage(),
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
	 * Validate an optional file upload for the item.
	 */
	private function validateCover(): bool
	{
		$cover = $this->request->getFile('cover');

		if ($cover === null || $cover->getError() === UPLOAD_ERR_NO_FILE) {
			return true;
		}

		if (! $cover->isValid() || $cover->hasMoved()) {
			return $this->validate([
				'cover' => [
					'rules' => 'uploaded[cover]',
					'errors' => [
						'uploaded' => 'The uploaded file is invalid.',
					],
				],
			]);
		}

		$maxSize = 102400; // 100 MiB, in KB for CI4 max_size

		return $this->validate([
			'cover' => [
				'rules' => "uploaded[cover]|max_size[cover,{$maxSize}]",
				'errors' => [
					'uploaded' => 'Please select a file.',
					'max_size' => 'The uploaded file must not exceed 100 MB.',
				],
			],
		]);
	}

	/**
	 * Find the manually uploaded thumbnail.
	 */
	private function findManualCover(int $itemId): ?array
	{
		$files = (new ItemFileModel())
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
	 * Find manual thumbnails that the current user may reuse.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function getReusableMediaFiles(int $targetItemId): array
	{
		$user = auth()->user();

		if (
			! $user->can('files.manage.all')
			&& ! $user->can('files.manage.own')
		) {
			return [];
		}

		$model = new ItemFileModel();

		$query = $model
			->select([
				'item_files.id',
				'item_files.item_id',
				'item_files.disk',
				'item_files.path',
				'item_files.original_name',
				'item_files.mime_type',
				'item_files.metadata',
				'items.title AS source_item_title',
			])
			->join(
				'items',
				'items.id = item_files.item_id'
			)
			->manualThumbnailsOnly()
			->where('item_files.item_id !=', $targetItemId)
			->where('items.deleted_at', null)
			->orderBy('item_files.id', 'DESC')
			->limit(100);

		if (! $user->can('files.manage.all')) {
			$query->where('items.owner_id', auth()->id());
		}

		$files = $query->findAll();

		$seen  = [];
		$media = [];

		foreach ($files as $file) {
			$metadata = ItemFileModel::decodeMetadata(
				$file['metadata'] ?? null
			);

			if (($metadata['source'] ?? null) !== 'manual') {
				continue;
			}

			// One entry per physical object, not per relation.
			$key = ItemFileModel::objectKey($file['disk'], $file['path']);

			if (isset($seen[$key])) {
				continue;
			}

			$seen[$key] = true;
			$media[]    = $file;
		}

		return $media;
	}

	/**
	 * Check whether the current user may reuse a media source file.
	 */
	private function canUseMediaSource(array $source): bool
	{
		$user = auth()->user();

		// find() skips soft-deleted items: media of trashed items
		// is not reusable by anyone.
		$sourceItem = $this->itemModel->find((int) $source['item_id']);

		if ($sourceItem === null) {
			return false;
		}

		if ($user->can('files.manage.all')) {
			return true;
		}

		return $user->can('files.manage.own')
			&& (int) $sourceItem['owner_id'] === (int) auth()->id();
	}

	/**
	 * Find the preferred thumbnail for dashboard display.
	 *
	 * Manual thumbnail has priority over generated thumbnail.
	 */
	private function findCoverImage(int $itemId): ?array
	{
		return (new ItemFileModel())->findPreferredThumbnail($itemId);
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

		$user      = auth()->user();
		$canViewAll = $user->can('items.view.all');

		if (! $canViewAll) {
			if (! $user->can('items.view.own')) {
				throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
			}

			$model->where('items.owner_id', auth()->id());
		}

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

		$allModel   = new ItemModel();
		$trashModel = new ItemModel();

		if (! $canViewAll) {
			$ownerId = (int) auth()->id();

			$allModel->where('owner_id', $ownerId);
			$trashModel->where('owner_id', $ownerId);
		}

		$allCount = $allModel->countAllResults();

		$trashCount = $trashModel
			->onlyDeleted()
			->countAllResults();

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
			'collections'    => $this->collectionModel->findAll(),
			'itemTypes'      => $this->availableItemTypes,
			'metadataFields' => $config->schemas,
			'selectedSchema' => $selectedSchema,
			'owners' => $this->canAssignOwner()
				? $this->getOwnerAccounts()
				: [],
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

		if ($this->canAssignOwner()) {
			$ownerData = $this->resolveOwnerData();

			if (isset($ownerData['errors'])) {
				return redirect()
					->back()
					->withInput()
					->with('errors', $ownerData['errors']);
			}
		} else {
			// Author can only assign the item to their own account.
			$ownerData = [
				'owner_id' => auth()->id(),
				'creator'  => null,
			];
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

		$data = [
			'ulid'             => generate_ulid(),
			'collection_id'    => $collectionId,
			'uploaded_by'      => auth()->id(),
			'owner_id'         => $ownerData['owner_id'],
			'title'            => $title,
			'description'      => $description !== '' ? $description : null,
			'slug'             => $this->itemModel->generateUniqueSlug($title),
			'item_type'        => $this->postString('item_type'),
			'item_date'        => $itemDate !== '' ? $itemDate : null,
			'status' 		   => $this->resolveStatus(
									$this->postString('status')
								  ),
			'creator'          => $ownerData['creator'],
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
			&& $cover->getError() !== UPLOAD_ERR_NO_FILE
		) {
			try {
				$this->fileUploader->upload(
					$itemId,
					$cover,
					'original',
					true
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
					->route('dashboard.items.edit', [$itemId])
					->with('warning', 'Item created, but file upload failed.');
			}
		}

		// Re-evaluate publication status and collection visibility.
		$thumbnailSynced = $this->thumbnailSynchronizer->sync($itemId);

		if (! $thumbnailSynced) {
			return redirect()
				->route('dashboard.items.index')
				->with(
					'warning',
					'Item created, but public thumbnail synchronization failed. '
					. 'Please check the application log.'
			);
		}

		return redirect()
			->route('dashboard.items.index')
			->with('success', 'Item created.');
	}

	// Edit
	public function edit(int $id): string
	{
		$item = $this->itemModel->find($id);
		$manualCover = $this->findManualCover($id);
		$coverImage  = $this->findCoverImage($id);

		if (! $item) {
			throw PageNotFoundException::forPageNotFound();
		}


		if (
			! auth()->user()->can('items.edit.all')
			&& (int) $item['owner_id'] !== (int) auth()->id()
		) {
			throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
		}

		$config = config(ItemTypes::class);

		$selectedSchema = $this->resolveItemType(
			$this->request->getGet('schema'),
			$item['metadata_schema'] ?? ($item['item_type'] ?? 'general')
		);

		$availableMedia = $this->getReusableMediaFiles($id);

		return view('dashboard/items/edit', [
			'item'           => $item,
			'collections'    => $this->collectionModel->findAll(),
			'itemTypes'      => $this->availableItemTypes,
			'metadataFields' => $config->schemas,
			'selectedSchema' => $selectedSchema,
			'manualCover'    => $manualCover,
			'coverImage'     => $coverImage,
			'availableMedia' => $availableMedia,
			'owners' => $this->canAssignOwner()
				? $this->getOwnerAccounts()
				: [],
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

		if (
			! auth()->user()->can('items.view.all')
			&& (int) $item['owner_id'] !== (int) auth()->id()
		) {
			throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
		}

		$manualCover = $this->findManualCover($id);
		$coverImage  = $this->findCoverImage($id);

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
			'item'        => $item,
			'files'       => $files,
			'counter'     => $counter,
			'manualCover' => $manualCover,
			'coverImage'  => $coverImage,
		]);
	}

	// Update
	public function update(int $id): RedirectResponse
	{
		$item = $this->itemModel->find($id);

		if (! $item) {
			throw PageNotFoundException::forPageNotFound();
		}

		if (
			! auth()->user()->can('items.edit.all')
			&& (int) $item['owner_id'] !== (int) auth()->id()
		) {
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

		if ($this->canAssignOwner()) {
			$ownerData = $this->resolveOwnerData();

			if (isset($ownerData['errors'])) {
				return redirect()
					->back()
					->withInput()
					->with('errors', $ownerData['errors']);
			}
		} else {
			$ownerData = [
				'owner_id' => $item['owner_id'],
				'creator'  => $item['creator'],
			];
		}

		$collectionValue	= $this->postString('collection_id');
		$collectionId		= $this->resolveCollectionId();
		$status				= $this->resolveStatus(
							  $this->postString('status'),
								(string) $item['status']
							  );

		if ($collectionValue !== '' && $collectionId === null) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'collection_id' => 'Please select a valid collection.',
				]);
		}

		if ($status !== 'draft' && $collectionId === null) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'collection_id' => 'A valid collection is required.',
				]);
		}

		$metadata = $this->collectMetadata($selectedSchema);

		$title = $this->postString('title');
		$description = $this->postString('description');
		$itemDate = $this->postString('item_date');

		$data = [
			'collection_id'   => $collectionId,
			'owner_id'        => $ownerData['owner_id'],
			'title'           => $title,
			'description'     => $description !== '' ? $description : null,
			'slug'            => $this->itemModel->generateUniqueSlug($title, $id),
			'item_type'       => $this->postString('item_type'),
			'item_date'       => $itemDate !== '' ? $itemDate : null,
			'status'          => $status,
			'creator'         => $ownerData['creator'],
			'metadata_schema' => $selectedSchema,
			'metadata'        => json_encode(
				$metadata,
				JSON_UNESCAPED_UNICODE
			),
		];

		if (! $this->itemModel->update($id, $data)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->itemModel->errors());
		}

		$cover = $this->request->getFile('cover');

		if (
			$cover !== null
			&& $cover->isValid()
			&& $cover->getError() !== UPLOAD_ERR_NO_FILE
		) {
			try {
				$this->fileUploader->upload(
					$id,
					$cover,
					'thumbnail'
				);
			} catch (\Throwable $e) {
				log_message(
					'error',
					'Thumbnail replacement failed for item {itemId}: {message}',
					[
						'itemId'  => $id,
						'message' => $e->getMessage(),
					]
				);

				$thumbnailSynced = $this->thumbnailSynchronizer->sync($id);

				$message = 'Item updated, but thumbnail replacement failed.';

				if (! $thumbnailSynced) {
					$message .= ' Public thumbnail synchronization also failed. '
						. 'Please check the application log.';
				}

				return redirect()
					->back()
					->with('warning', $message);
			}
		} elseif ((int) $this->request->getPost('library_file_id') > 0) {
			$source = (new ItemFileModel())->find(
				(int) $this->request->getPost('library_file_id')
			);

			if ($source === null || ! $this->canUseMediaSource($source)) {
				$this->thumbnailSynchronizer->sync($id);

				return redirect()
					->back()
					->with(
						'warning',
						'Item updated, but the selected media is not available.'
					);
			}

			try {
				$this->fileUploader->attachManualThumbnail(
					$id,
					(int) $source['id']
				);
			} catch (\Throwable $e) {
				log_message(
					'error',
					'Attaching media failed for item {itemId}: {message}',
					[
						'itemId'  => $id,
						'message' => $e->getMessage(),
					]
				);

				$this->thumbnailSynchronizer->sync($id);

				return redirect()
					->back()
					->with(
						'warning',
						'Item updated, but the selected media could not be attached.'
					);
			}
		} elseif ($this->request->getPost('remove_cover') === '1') {
			$thumbnailSynced = $this->fileUploader->removeManualCover($id);

			if (! $thumbnailSynced) {
				return redirect()
					->route('dashboard.items.index')
					->with(
						'warning',
						'Item updated and manual cover removed, but public thumbnail synchronization failed. '
						. 'Please check the application log.'
					);
			}
		}

		// Re-evaluate publication status and collection visibility.
		$thumbnailSynced = $this->thumbnailSynchronizer->sync($id);

		if (! $thumbnailSynced) {
			return redirect()
				->route('dashboard.items.index')
				->with(
					'warning',
					'Item updated, but public thumbnail synchronization failed. '
					. 'Please check the application log.'
				);
		}

		return redirect()
			->route('dashboard.items.index')
			->with('success', 'Item updated.');
	}

	/**
	 * Display the best available cover image in the dashboard.
	 */
	public function thumbnail(int $id)
	{
		$item = $this->itemModel->find($id);

		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		if (
			! auth()->user()->can('items.view.all')
			&& (int) $item['owner_id'] !== (int) auth()->id()
		) {
			throw PageNotFoundException::forPageNotFound();
		}

		$coverImage = $this->findCoverImage($id);

		if ($coverImage === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$allowedMimeTypes = [
			'image/jpeg',
			'image/png',
			'image/webp',
		];

		$mimeType = strtolower($coverImage['mime_type'] ?? '');

		if (! in_array($mimeType, $allowedMimeTypes, true)) {
			throw PageNotFoundException::forPageNotFound();
		}

		try {
			$diskName = ! empty($coverImage['disk'])
				? $coverImage['disk']
				: 'local';

			$disk = $this->storageManager->disk($diskName);
			$path = $coverImage['path'];

			if (! $disk->exists($path)) {
				throw PageNotFoundException::forPageNotFound();
			}

			$localPath = $disk->localPath($path);

			// Local storage: serve the file directly through DownloadResponse.
			if ($localPath !== null) {
				if (! is_file($localPath) || ! is_readable($localPath)) {
					throw PageNotFoundException::forPageNotFound();
				}

				return $this->response
					->download($localPath, null)
					->setFileName(
						$coverImage['stored_name'] ?? basename($path)
					)
					->setContentType($mimeType, '')
					->inline()
					->setHeader('X-Content-Type-Options', 'nosniff')
					->setHeader(
						'Cache-Control',
						'private, max-age=31536000, immutable'
					);
			}

			// Remote storage: redirect to a short-lived signed URL.
			$url = $disk->temporaryUrl(
				$path,
				new \DateTimeImmutable('+5 minutes'),
				[
					'ResponseContentDisposition' => 'inline',
					'ResponseContentType' => $mimeType,
					'ResponseCacheControl' => 'private, max-age=240',
				]
			);

			if ($url === null) {
				log_message(
					'error',
					'Unable to generate thumbnail URL for item {itemId}.',
					['itemId' => $id]
				);

				return $this->response->setStatusCode(503);
			}

			return redirect()
				->to($url)
				->setHeader(
					'Cache-Control',
					'private, max-age=240'
				);

		} catch (\League\Flysystem\FilesystemException $e) {
			log_message(
				'error',
				'Unable to read dashboard thumbnail for item {itemId}: {message}',
				[
					'itemId'  => $id,
					'message' => $e->getMessage(),
				]
			);

			return $this->response->setStatusCode(503);
		}
	}


	// Delete
	public function delete(int $id): RedirectResponse
	{
		$this->requirePermission('items.delete');

		$model = new ItemModel();
		$item = $model->find($id);

		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$this->assertItemAccess($item);

		if (! $model->delete($id)) {
			return redirect()
				->back()
				->with('error', 'Failed to delete item.');
		}

		// Re-evaluate publication status and collection visibility.
		$thumbnailSynced = $this->thumbnailSynchronizer->sync($id);

		if (! $thumbnailSynced) {
			return redirect()
				->route('dashboard.items.index')
				->with(
					'warning',
					'Item deleted, but public thumbnail synchronization failed. '
					. 'Please check the application log.'
				);
		}

		return redirect()
			->route('dashboard.items.index')
			->with('success', 'Item deleted.');
	}

	// Restore
	public function restore(int $id): RedirectResponse
	{
		$this->requirePermission('items.restore');

		$model = new ItemModel();

		$item = $model
			->withDeleted()
			->find($id);

		if ($item === null || $item['deleted_at'] === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$this->assertItemAccess($item);

		$updated = $model
			->protect(false)
			->update($id, [
				'deleted_at' => null,
			]);

		if (! $updated) {
			return redirect()
				->back()
				->with('error', 'Failed to restore item.');
		}

		// Re-evaluate publication status and collection visibility.
		$thumbnailSynced = $this->thumbnailSynchronizer->sync($id);

		if (! $thumbnailSynced) {
			return redirect()
				->route('dashboard.items.index')
				->with(
					'warning',
					'Item restored, but public thumbnail synchronization failed. '
					. 'Please check the application log.'
				);
		}

		return redirect()
			->route('dashboard.items.index')
			->with('success', 'Item restored.');
	}

	// Bulk
	public function bulk(): RedirectResponse
	{
		$this->requirePermission('items.bulk');

		$action = $this->postString('action');
		$submittedIds = $this->request->getPost('items');

		if (! is_array($submittedIds) || $submittedIds === []) {
			return redirect()
				->back()
				->with('error', 'No items selected.');
		}

		// Map each bulk action to its required permission.
		$permissions = [
			'restore'     => 'items.restore',
			'publish'     => 'items.publish',
			'archive'     => 'items.unpublish',
			'delete'      => 'items.delete',
			'force_delete' => 'items.force_delete',
		];

		if (! isset($permissions[$action])) {
			return redirect()
				->back()
				->with('error', 'Invalid bulk action.');
		}

		$this->requirePermission($permissions[$action]);

		// Validate and normalize submitted IDs.
		$itemIds = [];

		foreach ($submittedIds as $value) {
			if (
				! is_scalar($value)
				|| filter_var($value, FILTER_VALIDATE_INT) === false
				|| (int) $value < 1
			) {
				return redirect()
					->back()
					->with('error', 'Invalid item selection.');
			}

			$itemIds[] = (int) $value;
		}

		$itemIds = array_values(array_unique($itemIds));

		if ($itemIds === []) {
			return redirect()
				->back()
				->with('error', 'No valid items selected.');
		}

		// Load only items in the appropriate state and access scope.
		$model = new ItemModel();

		$isTrashAction = in_array(
			$action,
			['restore', 'force_delete'],
			true
		);

		if ($isTrashAction) {
			$model->onlyDeleted();
		}

		$user = auth()->user();

		if (! $user->can('items.view.all')) {
			if (! $user->can('items.view.own')) {
				throw PageNotFoundException::forPageNotFound();
			}

			$model->where('owner_id', auth()->id());
		}

		$items = $model
			->whereIn('id', $itemIds)
			->findAll();

		// Reject the entire request if any selected item is unavailable.
		if (count($items) !== count($itemIds)) {
			return redirect()
				->back()
				->with(
					'error',
					'One or more selected items are unavailable.'
				);
		}

		// Permanently delete selected trashed items.
		if ($action === 'force_delete') {
			$deleted     = 0;
			$failed      = 0;
			$syncFailed  = 0;

			foreach ($itemIds as $id) {
				if (! $this->purgeItem($id)) {
					$failed++;
					continue;
				}

				$deleted++;

				// The item no longer exists in the database.
				// Synchronization must remove its public thumbnail copies.
				if (! $this->thumbnailSynchronizer->sync((int) $id)) {
					$syncFailed++;
				}
			}

			if ($failed > 0 || $syncFailed > 0) {
				$message = $deleted . ' item(s) permanently deleted; '
					. $failed . ' deletion(s) failed; '
					. $syncFailed . ' thumbnail cleanup(s) failed.';

				return redirect()
					->back()
					->with('warning', $message);
			}

			return redirect()
				->back()
				->with(
					'success',
					$deleted . ' item(s) permanently deleted.'
				);
		}

		// Process other bulk actions in one database transaction.
		$db = \Config\Database::connect();
		$db->transBegin();

		foreach ($itemIds as $id) {
			$itemModel = new ItemModel();

			$result = match ($action) {
				'restore' => $itemModel
					->protect(false)
					->update($id, [
						'deleted_at' => null,
					]),

				'publish' => $itemModel->update($id, [
					'status' => 'published',
				]),

				'archive' => $itemModel->update($id, [
					'status' => 'archived',
				]),

				'delete' => $itemModel->delete($id),

				default => false,
			};

			if (! $result) {
				$db->transRollback();

				return redirect()
					->back()
					->with('error', 'Bulk action failed.');
			}
		}

		$db->transCommit();

		if ($db->transStatus() === false) {
			return redirect()
				->back()
				->with('error', 'Bulk action transaction failed.');
		}

		$syncFailed = 0;

		foreach ($itemIds as $itemId) {
			if (! $this->thumbnailSynchronizer->sync((int) $itemId)) {
				$syncFailed++;
			}
		}

		$messages = [
			'restore' => 'Items restored.',
			'publish' => 'Items published.',
			'archive' => 'Items archived.',
			'delete'  => 'Items deleted.',
		];

		if ($syncFailed > 0) {
			return redirect()
				->back()
				->with(
					'warning',
					$messages[$action]
					. ' However, public thumbnail synchronization failed for '
					. $syncFailed
					. ' item(s). Please check the application log.'
				);
		}

		return redirect()
			->back()
			->with('success', $messages[$action]);
	}

	// Force Delete
	public function forceDelete(int $id): RedirectResponse
	{
		$this->requirePermission('items.force_delete');

		if (! $this->purgeItem($id)) {
			return redirect()
				->back()
				->with('error', 'Item not found in trash or deletion failed.');
		}

		$thumbnailSynced = $this->thumbnailSynchronizer->sync($id);

		if (! $thumbnailSynced) {
			return redirect()
				->back()
				->with(
					'warning',
					'Item permanently deleted, but public thumbnail cleanup failed. '
					. 'Please check the application log.'
				);
		}

		return redirect()
			->back()
			->with('success', 'Item permanently deleted.');
	}

}