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

use App\Libraries\FileAccessService;
use App\Libraries\ItemCoverManager;
use App\Libraries\ItemImagePreviewService;
use App\Libraries\ItemFileUploader;
use App\Libraries\ItemPolicy;
use App\Libraries\ItemPurger;

use App\Libraries\Metadata\MetadataSchemaManager;
use App\Libraries\Metadata\MetadataService;

use Config\ItemTypes;

use App\Libraries\Storage\StorageManager;

use App\Libraries\ThumbnailVisibilitySynchronizer;

class ItemController extends BaseController
{

	protected ItemModel $itemModel;
	protected CollectionModel $collectionModel;

	protected ItemFileUploader $fileUploader;

	protected StorageManager $storageManager;

	protected MetadataSchemaManager $schemaManager;

	protected MetadataService $metadataService;

	protected ItemPurger $itemPurger;

	protected ItemCoverManager $coverManager;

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

		$this->schemaManager  = service('metadataSchemas');
		$this->metadataService = service('metadata');

		$this->itemPurger = new ItemPurger($this->storageManager);

		$this->thumbnailSynchronizer = new ThumbnailVisibilitySynchronizer(
			$this->storageManager
		);

		$this->coverManager = new ItemCoverManager(
			$this->fileUploader,
			$this->thumbnailSynchronizer
		);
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
			->where('active', 1)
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
		if (! (new ItemPolicy())->canView($item)) {
			throw PageNotFoundException::forPageNotFound();
		}
	}


	/**
	 * Resolve and validate the selected item owner.
	 *
	 * @return array{owner_id: int}|array{errors: array<string, string>}
	 */
	private function resolveOwnerData(): array
	{
		$ownerValue = $this->postString('owner_id');

		if (! ctype_digit($ownerValue) || (int) $ownerValue < 1) {
			return [
				'errors' => [
					'owner_id' => 'Please select a valid owner account.',
				],
			];
		}

		$ownerId = (int) $ownerValue;

		$ownerExists = db_connect()
			->table('users')
			->where('id', $ownerId)
			->where('active', 1)
			->countAllResults() > 0;

		if (! $ownerExists) {
			return [
				'errors' => [
					'owner_id' => 'Selected owner account does not exist or is not active.',
				],
			];
		}

		return [
			'owner_id' => $ownerId,
		];
	}

	/**
	 * Permanently delete a trashed item after permission and scope checks.
	 */
	private function purgeItem(int $id): bool
	{
		if (! auth()->user()->can('items.force_delete')) {
			return false;
		}

		$item = (new ItemModel())
			->withDeleted()
			->find($id);

		if ($item === null || $item['deleted_at'] === null) {
			return false;
		}

		$this->assertItemAccess($item);

		return $this->itemPurger->purge($id);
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
	 * Find the preferred thumbnail for dashboard display.
	 *
	 * Generated thumbnail variants are preferred; the manual source is the fallback.
	 */
	private function findCoverImage(int $itemId): ?array
	{
		return (new ItemFileModel())->findPreviewSource($itemId);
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

		// Only active schemas can be selected for new items.
		$schemas = $this->schemaManager->all(true);

		$requestedSchema = $this->request->getPost('metadata_schema');

		if (
			is_string($requestedSchema)
			&& isset($schemas[$requestedSchema])
		) {
			$selectedSchema = $requestedSchema;
		} else {
			$selectedSchema = isset($schemas['general'])
				? 'general'
				: (string) (array_key_first($schemas) ?? '');
		}

		$oldMetadata = old('metadata', []);
		$oldMetadata = is_array($oldMetadata) ? $oldMetadata : [];

		$metadataForms = [];

		foreach ($schemas as $schemaKey => $schema) {
			$values = $schemaKey === $selectedSchema
				? $oldMetadata
				: [];

			$metadataForms[$schemaKey] = $this->metadataService->renderForm(
				$schema['fields'] ?? [],
				$values
			);
		}

		return view('dashboard/items/create', [
			'collections'    => $this->collectionModel->findAll(),
			'itemTypes'      => $config->types,
			'schemas'        => $schemas,
			'metadataForms'  => $metadataForms,
			'selectedSchema' => $selectedSchema,
			'owners'         => $this->canAssignOwner()
				? $this->getOwnerAccounts()
				: [],
			'tags'           => auth()->user()->can('tags.assign')
				? service('tags')->getAllTags()
				: [],
		]);
	}

	// Store
	public function store(): RedirectResponse
	{

		$selectedSchema = $this->postString('metadata_schema');

		$schema = $this->schemaManager->getActive($selectedSchema);

		if ($selectedSchema === '' || $schema === null) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'metadata_schema' => 'Please select a valid active metadata schema.',
				]);
		}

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
				'owner_id' => (int) auth()->id(),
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

		$submittedMetadata = $this->request->getPost('metadata');

		if (! is_array($submittedMetadata)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'metadata' => 'Invalid metadata submission.',
				]);
		}

		$title = $this->postString('title');

		$description = $this->postString('description');

		$requestedStatus = $this->postString('status');

		$status = $this->resolveStatus(
			$requestedStatus !== '' ? $requestedStatus : 'draft'
		);

		$preparedMetadata = $this->metadataService->prepare(
			$selectedSchema,
			$submittedMetadata,
			[],
			$status !== 'draft'
		);

		if ($preparedMetadata['errors'] !== []) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $preparedMetadata['errors']);
		}

		$metadata = $preparedMetadata['metadata'];
		$schema = $preparedMetadata['schema'];

		$canAssignTags = auth()->user()->can('tags.assign');
		$tagIds        = [];

		if ($canAssignTags) {
			$tagIds = $this->request->getPost('tags') ?? [];

			if (! is_array($tagIds)) {
				return redirect()
					->back()
					->withInput()
					->with('errors', [
						'tags' => 'Invalid tag selection.',
					]);
			}
		}

		$data = [
			'ulid'             => generate_ulid(),
			'collection_id'    => $collectionId,
			'created_by'       => auth()->id(),
			'owner_id'         => $ownerData['owner_id'],
			'title'            => $title,
			'description'      => $description !== '' ? $description : null,
			'slug'             => $this->itemModel->generateUniqueSlug($title),
			'item_type' 	   => config(ItemTypes::class)->resolve(
									$this->request->getPost('item_type')
								  ),
			'status'		   => $status,
			'metadata_schema'  => $selectedSchema,
			'metadata_version' => (int) $schema['version'],
			'metadata'         => $this->metadataService->encode($metadata),
		];

		$db = db_connect();

		$db->transBegin();

		try {
			if (! $this->itemModel->insert($data)) {
				$errors = $this->itemModel->errors();

				$db->transRollback();

				return redirect()
					->back()
					->withInput()
					->with('errors', $errors);
			}

			$itemId = (int) $this->itemModel->getInsertID();

			if (
				$canAssignTags
				&& ! service('tags')->syncItemTags($itemId, $tagIds)
			) {
				$db->transRollback();

				return redirect()
					->back()
					->withInput()
					->with('errors', [
						'tags' => 'Failed to save item tags. Please try again.',
					]);
			}

			if ($db->transStatus() === false) {
				$db->transRollback();

				return redirect()
					->back()
					->withInput()
					->with('error', 'Failed to save item. Please try again.');
			}

			$db->transCommit();

		} catch (\InvalidArgumentException $e) {
			// Invalid or deleted tag IDs: show the reason next to the tag field.
			$db->transRollback();

			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'tags' => $e->getMessage(),
				]);
		} catch (\Throwable $e) {
			$db->transRollback();

			log_message(
				'error',
				'Failed to create item or sync tags: {message}',
				['message' => $e->getMessage()]
			);

			return redirect()
				->back()
				->withInput()
				->with('error', 'Failed to save item. Please try again.');
		}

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
		$thumbnailSynced = $this->fileUploader->refreshThumbnail($itemId);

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
	public function edit(int $id): string|RedirectResponse
	{
		$item = $this->itemModel->find($id);

		if (! $item) {
			throw PageNotFoundException::forPageNotFound();
		}

		$policy = new ItemPolicy();

		if (! $policy->canEdit($item, true)) {
			throw PageNotFoundException::forPageNotFound();
		}

		if (! $policy->canEdit($item)) {
			return redirect()
				->route('dashboard.items.show', [$id])
				->with('error', 'This item is locked and can only be edited by a manager.');
		}

		$config = config(ItemTypes::class);

		// Load all schemas to preserve an existing inactive schema.
		$allSchemas = $this->schemaManager->all(false);

		// Only active schemas are available for switching.
		$activeSchemas = $this->schemaManager->all(true);

		$currentSchema = (string) ($item['metadata_schema'] ?? 'general');
		$requestedSchema = $this->request->getGet('schema');

		// An explicitly requested schema must be active.
		// Otherwise, keep the item's current schema, including if inactive.
		if (
			is_string($requestedSchema)
			&& isset($activeSchemas[$requestedSchema])
		) {
			$selectedSchema = $requestedSchema;
		} else {
			$selectedSchema = $currentSchema;
		}

		// Include the current schema even when it is inactive.
		$schemas = $activeSchemas;

		if (isset($allSchemas[$selectedSchema])) {
			$schemas[$selectedSchema] = $allSchemas[$selectedSchema];
		}

		// Preserve unknown schema keys instead of silently replacing them.
		$schemaUnavailable = ! isset($allSchemas[$selectedSchema]);

		$metadata = $this->metadataService->decode(
			$item['metadata'] ?? null
		);

		$oldMetadata = old('metadata', $metadata);
		$oldMetadata = is_array($oldMetadata) ? $oldMetadata : [];

		$metadataForms = [];

		foreach ($schemas as $schemaKey => $schema) {
			$values = $schemaKey === $selectedSchema
				? $oldMetadata
				: [];

			$metadataForms[$schemaKey] = $this->metadataService->renderForm(
				$schema['fields'] ?? [],
				$values
			);
		}

		$user = auth()->user();

		$canUseLibrary = $user->can('files.manage.all')
			|| $user->can('files.manage.own');

		$manualCover = $this->coverManager->findManualCover($id);
		$coverImage  = $this->findCoverImage($id);

		// How many active items use the manual cover's physical object.
		$coverUsageCount = 0;

		if ($manualCover !== null) {
			$usage = (new ItemFileModel())->countObjectReferences([[
				'disk' => (string) $manualCover['disk'],
				'path' => (string) $manualCover['path'],
			]]);

			$coverUsageCount = $usage[ItemFileModel::objectKey(
				(string) $manualCover['disk'],
				(string) $manualCover['path']
			)] ?? 1;
		}

		$canAssignTags = $user->can('tags.assign');

		$tags = $canAssignTags
			? service('tags')->getAllTags()
			: [];

		$selectedTags = $canAssignTags
			? service('tags')->getItemTagIds($id)
			: [];

		return view('dashboard/items/edit', [
			'item'             => $item,
			'collections'      => $this->collectionModel->findAll(),
			'itemTypes'        => $config->types,
			'schemas'          => $schemas,
			'metadataForms'    => $metadataForms,
			'schemaUnavailable' => $schemaUnavailable,
			'selectedSchema'   => $selectedSchema,
			'canAssignTags' 	=> $canAssignTags,
			'tags'          	=> $tags,
			'selectedTags'  	=> $selectedTags,
			'manualCover'      => $manualCover,
			'coverImage'       => $coverImage,
			'canUseLibrary'    => $canUseLibrary,
			'coverUsageCount'  => $coverUsageCount,
			'canLock'          => $policy->canLock(),
			'isLocked'         => $policy->isLocked($item),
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

		if (! (new ItemPolicy())->canView($item)) {
			throw PageNotFoundException::forPageNotFound();
		}

		$manualCover = $this->coverManager->findManualCover($id);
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

		$policy = new ItemPolicy();

		if (! $policy->canEdit($item, true)) {
			throw PageNotFoundException::forPageNotFound();
		}

		if (! $policy->canEdit($item)) {
			return redirect()
				->route('dashboard.items.show', [$id])
				->with('error', 'This item is locked and can only be edited by a manager.');
		}

		$currentSchema = (string) ($item['metadata_schema'] ?? 'general');
		$selectedSchema = $this->postString('metadata_schema');

		if ($selectedSchema === '') {
			$selectedSchema = $currentSchema;
		}

		$allowInactiveSchema = false;

		if ($selectedSchema === $currentSchema) {
			// Schema yang sedang digunakan boleh tetap dipakai
			// meskipun sekarang berstatus inactive.
			$schema = $this->schemaManager->get($selectedSchema);
			$allowInactiveSchema = true;
		} else {
			// Schema baru wajib berstatus active.
			$schema = $this->schemaManager->getActive($selectedSchema);
		}

		if ($schema === null) {
			return redirect()->back()
				->withInput()
				->with('errors', [
					'metadata_schema' => 'Metadata schema tidak tersedia atau tidak valid. Silakan pilih schema yang aktif.',
				]);
		}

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
				'owner_id' => (int) $item['owner_id'],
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

		$submittedMetadata = $this->request->getPost('metadata');

		if ($submittedMetadata === null) {
			$submittedMetadata = [];
		}

		if (! is_array($submittedMetadata)) {
			return redirect()->back()
				->withInput()
				->with('errors', [
					'metadata' => 'Format metadata tidak valid.',
				]);
		}

		$existingMetadata = $this->metadataService->decode(
			$item['metadata'] ?? null
		);

		$preparedMetadata = $this->metadataService->prepare(
			$selectedSchema,
			$submittedMetadata,
			$existingMetadata,
			$status !== 'draft',
			$allowInactiveSchema
		);

		if ($preparedMetadata['errors'] !== []) {
			return redirect()->back()
				->withInput()
				->with('errors', $preparedMetadata['errors']);
		}

		$metadata = $preparedMetadata['metadata'];
		$schema = $preparedMetadata['schema'];

		$canAssignTags = auth()->user()->can('tags.assign');
		$tagIds        = [];

		if ($canAssignTags) {
			$tagIds = $this->request->getPost('tags') ?? [];

			if (! is_array($tagIds)) {
				return redirect()
					->back()
					->withInput()
					->with('errors', [
						'tags' => 'Invalid tag selection.',
					]);
			}
		}

		$title = $this->postString('title');
		$description = $this->postString('description');

		$data = [
			'collection_id'   => $collectionId,
			'owner_id'        => $ownerData['owner_id'],
			'title'           => $title,
			'description'     => $description !== '' ? $description : null,
			'slug'            => $this->itemModel->generateUniqueSlug($title, $id),
			'item_type' 	  => config(ItemTypes::class)->resolve(
								 $this->request->getPost('item_type'),
								 (string) $item['item_type']
							     ),
			'status'          => $status,
			'metadata_schema' => $selectedSchema,
			'metadata_version' => (int) $schema['version'],
			'metadata' => $this->metadataService->encode($metadata),
		];

		// Only lock managers may change the lock; others keep it untouched.
		if ($policy->canLock()) {
			$data['is_locked'] = (bool) $this->request->getPost('is_locked');
		}

		$db = db_connect();
		$db->transBegin();

		try {
			if (! $this->itemModel->update($id, $data)) {
				$errors = $this->itemModel->errors();

				$db->transRollback();

				return redirect()
					->back()
					->withInput()
					->with('errors', $errors);
			}

			if (
				$canAssignTags
				&& ! service('tags')->syncItemTags($id, $tagIds)
			) {
				$db->transRollback();

				return redirect()
					->back()
					->withInput()
					->with('errors', [
						'tags' => 'Failed to save item tags. Please try again.',
					]);
			}

			if ($db->transStatus() === false) {
				$db->transRollback();

				return redirect()
					->back()
					->withInput()
					->with('error', 'Failed to update item. Please try again.');
			}

			$db->transCommit();
		} catch (\InvalidArgumentException $e) {
			// Invalid or deleted tag IDs: show the reason next to the tag field.
			$db->transRollback();

			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'tags' => $e->getMessage(),
				]);
		} catch (\Throwable $e) {
			$db->transRollback();

			log_message(
				'error',
				'Failed to update item or synchronize tags: ' . $e->getMessage()
			);

			return redirect()
				->back()
				->withInput()
				->with('error', 'Failed to update item. Please try again.');
		}

		$outcome = $this->coverManager->apply(
			$id,
			$this->request->getFile('cover'),
			(int) $this->request->getPost('library_file_id'),
			$this->request->getPost('remove_cover') === '1'
		);

		// The item status/collection may have changed even when no cover action was submitted.
		if (! $this->fileUploader->refreshThumbnail($id)) {
			$outcome['level'] = 'warning';
			$outcome['message'] .= ' Thumbnail generation/synchronization failed. Please check the application log.';
		}

		$redirect = $outcome['redirect'] === 'back'
			? redirect()->back()
			: redirect()->route('dashboard.items.index');

		return $redirect->with($outcome['level'], $outcome['message']);
	}

	/**
	 * Display the best available cover image in the dashboard.
	 */
	public function thumbnail(int $id)
	{
		$item = $this->itemModel->find($id);
		if ($item === null || ! (new ItemPolicy())->canView($item)) {
			throw PageNotFoundException::forPageNotFound();
		}

		$fileModel = new ItemFileModel();
		$source = $fileModel->findPreviewSource($id);
		if ($source === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		// Original images follow Per-File Access Control. Decorative thumbnails do not.
		if (
			($source['kind'] ?? '') === 'original'
			&& (new FileAccessService())->decideDashboard($source) !== FileAccessService::ALLOW
		) {
			return $this->response->setStatusCode(403);
		}

		try {
			$preview = (new ItemImagePreviewService($this->storageManager))
				->getPreview($source);
			$diskName = trim((string) ($source['disk'] ?? ''));
			if ($diskName === '') {
				$diskName = $this->storageManager->defaultDiskName();
			}
			$disk = $this->storageManager->disk($diskName);
			$localPath = $disk->localPath($preview['path']);
			$filename = basename($preview['path']);

			if ($localPath !== null) {
				if (! is_file($localPath) || ! is_readable($localPath)) {
					throw PageNotFoundException::forPageNotFound();
				}

				return $this->response
					->download($localPath, null)
					->setFileName($filename)
					->setContentType($preview['mime_type'], '')
					->inline()
					->setHeader('X-Content-Type-Options', 'nosniff')
					->setHeader('Cache-Control', 'private, no-store, max-age=0');
			}

			// Remote private preview: stream through Emun, never expose a public object URL.
			$stream = $disk->readStream($preview['path']);
			if (! is_resource($stream)) {
				return $this->response->setStatusCode(503);
			}

			try {
				$body = stream_get_contents($stream);
			} finally {
				if (is_resource($stream)) {
					fclose($stream);
				}
			}

			if (! is_string($body) || $body === '') {
				return $this->response->setStatusCode(503);
			}

			return $this->response
				->setStatusCode(200)
				->setContentType($preview['mime_type'], '')
				->setBody($body)
				->setHeader('Content-Disposition', 'inline; filename="' . $filename . '"')
				->setHeader('X-Content-Type-Options', 'nosniff')
				->setHeader('Cache-Control', 'private, no-store, max-age=0');
		} catch (PageNotFoundException $e) {
			throw $e;
		} catch (\Throwable $e) {
			log_message('error', 'Unable to create dashboard preview for item {itemId}: {message}', [
				'itemId' => $id,
				'message' => $e->getMessage(),
			]);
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
		$thumbnailSynced = $this->fileUploader->refreshThumbnail($id);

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
		$thumbnailSynced = $this->fileUploader->refreshThumbnail($id);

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

		// Validate publication requirements before starting the transaction.
		if ($action === 'publish') {
			foreach ($items as $row) {
				$itemId = (int) $row['id'];

				// A published item must belong to an existing collection.
				$collectionId = (int) ($row['collection_id'] ?? 0);

				if (
					$collectionId < 1
					|| $this->collectionModel->find($collectionId) === null
				) {
					return redirect()
						->back()
						->with(
							'error',
							'Item #' . $itemId . ' has no valid collection and cannot be published.'
						);
				}

				// Validate existing metadata against its current schema.
				$schemaKey = (string) ($row['metadata_schema'] ?? 'general');

				$existingMetadata = $this->metadataService->decode(
					$row['metadata'] ?? null
				);

				$preparedMetadata = $this->metadataService->prepare(
					$schemaKey,
					[],
					$existingMetadata,
					true,
					true
				);

				if ($preparedMetadata['errors'] !== []) {
					return redirect()
						->back()
						->with(
							'error',
							'Item #' . $itemId . ' cannot be published: '
							. implode(' ', $preparedMetadata['errors'])
						);
				}
			}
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

		if ($db->transStatus() === false) {
			$db->transRollback();

			return redirect()
				->back()
				->with('error', 'Bulk action transaction failed.');
		}

		if ($db->transCommit() === false) {
			$db->transRollback();

			return redirect()
				->back()
				->with('error', 'Bulk action transaction failed.');
		}

		$syncFailed = 0;

		foreach ($itemIds as $itemId) {
			if (! $this->fileUploader->refreshThumbnail((int) $itemId)) {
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