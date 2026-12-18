<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

use App\Models\ItemModel;
use App\Models\ItemFileModel;
use App\Models\ItemCounterModel;

use App\Models\CollectionModel;
use CodeIgniter\Exceptions\PageNotFoundException;

use App\Libraries\Items\ItemThumbnailManager;
use App\Libraries\Files\ItemFileUploader;
use App\Libraries\Items\ItemPolicy;
use App\Libraries\Items\ItemPurger;
use App\Libraries\Items\ItemBulkActionService;
use App\Libraries\Items\ItemInputResolver;
use App\Libraries\Items\ItemListFilters;
use App\Libraries\Items\ItemListQuery;
use App\Libraries\Items\ItemMetadataFormBuilder;
use App\Libraries\Items\ItemWriter;

use App\Libraries\Metadata\MetadataSchemaManager;
use App\Libraries\Metadata\MetadataService;

use Config\ItemTypes;

use App\Libraries\Storage\StorageManager;

use App\Libraries\Thumbnails\ThumbnailService;

class ItemController extends BaseController
{

	protected ItemModel $itemModel;
	protected CollectionModel $collectionModel;

	protected ItemFileUploader $fileUploader;

	protected StorageManager $storageManager;

	protected MetadataSchemaManager $schemaManager;

	protected MetadataService $metadataService;

	protected ItemBulkActionService $bulkActions;

	protected ItemMetadataFormBuilder $metadataForms;

	protected ItemThumbnailManager $thumbnailManager;

	protected ItemInputResolver $input;

	protected ItemWriter $writer;

	protected ItemPolicy $policy;

	// Constructor
	public function __construct()
	{
		$this->itemModel = new ItemModel();
		$this->collectionModel = new CollectionModel();
		$this->fileUploader = new ItemFileUploader();
		$this->storageManager = service('storage');

		$this->schemaManager  = service('metadataSchemas');
		$this->metadataService = service('metadata');

		$this->metadataForms = new ItemMetadataFormBuilder(
			$this->schemaManager,
			$this->metadataService
		);

		$this->bulkActions = new ItemBulkActionService(
			new ItemPurger($this->storageManager),
			$this->metadataService
		);

		$this->thumbnailManager = new ItemThumbnailManager(
			new ThumbnailService($this->storageManager)
		);

		$this->writer = new ItemWriter($this->itemModel);

		$this->policy = new ItemPolicy();
	}

	public function initController(
		RequestInterface $request,
		ResponseInterface $response,
		LoggerInterface $logger
	) {
		parent::initController($request, $response, $logger);

		$this->input = new ItemInputResolver(
			$this->request,
			$this->collectionModel,
			$this->policy
		);
	}

	/**
	 * Redirect back to the form with its input and field errors.
	 *
	 * @param array<string, string> $errors
	 */
	private function backWithErrors(array $errors): RedirectResponse
	{
		return redirect()
			->back()
			->withInput()
			->with('errors', $errors);
	}

	/**
	 * Redirect back to the form with its input and a general error.
	 */
	private function backWithError(string $message): RedirectResponse
	{
		return redirect()
			->back()
			->withInput()
			->with('error', $message);
	}

	/**
	 * The redirect for a failed ItemWriter save, or null when it saved.
	 *
	 * @param array{id: int}|array{errors: array<string, string>}|array{error: string} $result
	 */
	private function saveFailure(array $result): ?RedirectResponse
	{
		if (isset($result['errors'])) {
			return $this->backWithErrors($result['errors']);
		}

		if (isset($result['error'])) {
			return $this->backWithError($result['error']);
		}

		return null;
	}

	/**
	 * Load an item the current user may edit.
	 *
	 * Returns a redirect to the item page when only its lock stands in the
	 * way, so the user learns why.
	 *
	 * @return array<string, mixed>|RedirectResponse
	 *
	 * @throws PageNotFoundException When the item does not exist or is
	 *                               outside the user's edit scope.
	 */
	private function findEditableItem(int $id): array|RedirectResponse
	{
		$item = $this->itemModel->find($id);

		if (! $item || ! $this->policy->canEdit($item, true)) {
			throw PageNotFoundException::forPageNotFound();
		}

		if (! $this->policy->canEdit($item)) {
			return redirect()
				->route('dashboard.items.show', [$id])
				->with('error', 'This item is locked and can only be edited by a manager.');
		}

		return $item;
	}

	/**
	 * The item columns that store and update fill from the same fields.
	 *
	 * @param array{metadata: array<string, mixed>, schema: array<string, mixed>} $preparedMetadata
	 * @param array<string, mixed>|null $item The item being updated, or null for a new one.
	 *
	 * @return array<string, mixed>
	 */
	private function itemFields(
		?int $collectionId,
		int $ownerId,
		string $status,
		string $schemaKey,
		array $preparedMetadata,
		?array $item = null
	): array {
		$title       = $this->input->string('title');
		$description = $this->input->string('description');

		return [
			'collection_id'    => $collectionId,
			'owner_id'         => $ownerId,
			'title'            => $title,
			'description'      => $description !== '' ? $description : null,
			'slug'             => $this->resolveSlug($title, $item),
			'item_type'        => config(ItemTypes::class)->resolve(
				$this->request->getPost('item_type'),
				$item === null ? 'document' : (string) $item['item_type']
			),
			'status'           => $status,
			'metadata_schema'  => $schemaKey,
			'metadata_version' => (int) $preparedMetadata['schema']['version'],
			'metadata'         => $this->metadataService->encode($preparedMetadata['metadata']),
		];
	}

	/**
	 * The slug to save, WordPress style: once an item has a slug it stays
	 * put when the title changes, so public links and search-engine
	 * indexes keep working.
	 *
	 * - New item: the posted slug, or one made from the title when empty.
	 * - Existing item: the current slug, unless the user typed a different
	 *   one. Clearing the field on purpose rebuilds it from the title.
	 *   A form that does not post the field at all keeps the slug.
	 *
	 * @param array<string, mixed>|null $item The item being updated, or null for a new one.
	 */
	private function resolveSlug(string $title, ?array $item): string
	{
		$posted    = $this->request->getPost('slug');
		$requested = is_string($posted) ? trim($posted) : '';
		$ignoreId  = $item === null ? null : (int) $item['id'];

		if ($item !== null) {
			$current = (string) ($item['slug'] ?? '');

			$keepCurrent = $current !== '' && (
				$posted === null
				|| ($requested !== '' && url_title($requested, '-', true) === $current)
			);

			if ($keepCurrent) {
				return $current;
			}
		}

		return $this->itemModel->generateUniqueSlug(
			$requested !== '' ? $requested : $title,
			$ignoreId
		);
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

	// Index
	public function index(): string
	{
		$filters = ItemListFilters::fromRequest($this->request);
		$query   = new ItemListQuery();

		$list   = $query->paginate($filters);
		$counts = $query->counts();

		return view('dashboard/items/index', [
			'items'        => $list['items'],
			'pager'        => $list['pager'],
			'keyword'      => $filters->keyword,
			'collectionId' => $filters->collectionId,
			'status'       => $filters->status,
			'sort'         => $filters->sort,
			'view'         => $filters->view,
			'isTrashView'  => $filters->isTrashView(),
			'allCount'     => $counts['all'],
			'trashCount'   => $counts['trash'],
			'collections'  => $this->collectionModel->findAll(),
		]);
	}

	// Create
	public function create(): string
	{
		$config = config(ItemTypes::class);

		$forms = $this->metadataForms->forCreate(
			$this->request->getPost('metadata_schema')
		);

		return view('dashboard/items/create', [
			'collections'    => $this->collectionModel->findAll(),
			'itemTypes'      => $config->types,
			'schemas'        => $forms['schemas'],
			'metadataForms'  => $forms['metadataForms'],
			'selectedSchema' => $forms['selectedSchema'],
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
		$selectedSchema = $this->input->string('metadata_schema');

		$schema = $this->schemaManager->getActive($selectedSchema);

		if ($selectedSchema === '' || $schema === null) {
			return $this->backWithErrors([
				'metadata_schema' => 'Please select a valid active metadata schema.',
			]);
		}

		if (! $this->validateCover()) {
			return $this->backWithErrors($this->validator->getErrors());
		}

		$owner = $this->input->owner((int) auth()->id());

		if (isset($owner['errors'])) {
			return $this->backWithErrors($owner['errors']);
		}

		$collectionId = $this->input->collectionId();

		if ($collectionId === null) {
			return $this->backWithErrors([
				'collection_id' => 'Please select a valid collection.',
			]);
		}

		$submittedMetadata = $this->request->getPost('metadata');

		if (! is_array($submittedMetadata)) {
			return $this->backWithErrors([
				'metadata' => 'Invalid metadata submission.',
			]);
		}

		$requestedStatus = $this->input->string('status');

		$status = $this->input->status(
			$requestedStatus !== '' ? $requestedStatus : 'draft'
		);

		$preparedMetadata = $this->metadataService->prepare(
			$selectedSchema,
			$submittedMetadata,
			[],
			$status !== 'draft'
		);

		if ($preparedMetadata['errors'] !== []) {
			return $this->backWithErrors($preparedMetadata['errors']);
		}

		$tags = $this->input->tagIds();

		if (isset($tags['errors'])) {
			return $this->backWithErrors($tags['errors']);
		}

		$result = $this->writer->create(
			[
				'ulid'       => generate_ulid(),
				'created_by' => auth()->id(),
			] + $this->itemFields(
				$collectionId,
				$owner['owner_id'],
				$status,
				$selectedSchema,
				$preparedMetadata
			),
			$tags['tag_ids']
		);

		$failure = $this->saveFailure($result);

		if ($failure !== null) {
			return $failure;
		}

		$itemId = $result['id'];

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

		return redirect()
			->route('dashboard.items.index')
			->with('success', 'Item created.');
	}

	// Edit
	public function edit(int $id): string|RedirectResponse
	{
		$item = $this->findEditableItem($id);

		if ($item instanceof RedirectResponse) {
			return $item;
		}

		$config = config(ItemTypes::class);

		$forms = $this->metadataForms->forEdit(
			$item,
			$this->request->getGet('schema')
		);

		$user = auth()->user();

		$canUseLibrary = $user->can('media.use');

		$thumbnail = $this->thumbnailManager->dashboardThumbnail($id, $user);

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
			'schemas'          => $forms['schemas'],
			'metadataForms'    => $forms['metadataForms'],
			'schemaUnavailable' => $forms['schemaUnavailable'],
			'selectedSchema'   => $forms['selectedSchema'],
			'canAssignTags' 	=> $canAssignTags,
			'tags'          	=> $tags,
			'selectedTags'  	=> $selectedTags,
			'thumbnail'        => $thumbnail,
			'canUseLibrary'    => $canUseLibrary,
			'canLock'          => $this->policy->canLock(),
			'isLocked'         => $this->policy->isLocked($item),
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

		$this->policy->authorizeView($item);

		$thumbnail = $this->thumbnailManager->dashboardThumbnail($id);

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
			'thumbnail'   => $thumbnail,
		]);
	}

	// Update
	public function update(int $id): RedirectResponse
	{
		$item = $this->findEditableItem($id);

		if ($item instanceof RedirectResponse) {
			return $item;
		}

		$currentSchema  = (string) ($item['metadata_schema'] ?? 'general');
		$selectedSchema = $this->input->string('metadata_schema');

		if ($selectedSchema === '') {
			$selectedSchema = $currentSchema;
		}

		// The item's current schema stays usable even when it is now
		// inactive; switching to another schema requires an active one.
		$allowInactiveSchema = $selectedSchema === $currentSchema;

		$schema = $allowInactiveSchema
			? $this->schemaManager->get($selectedSchema)
			: $this->schemaManager->getActive($selectedSchema);

		if ($schema === null) {
			return $this->backWithErrors([
				'metadata_schema' => 'Metadata schema tidak tersedia atau tidak valid. Silakan pilih schema yang aktif.',
			]);
		}

		if (! $this->validateCover()) {
			return $this->backWithErrors($this->validator->getErrors());
		}

		$owner = $this->input->owner((int) $item['owner_id']);

		if (isset($owner['errors'])) {
			return $this->backWithErrors($owner['errors']);
		}

		$collectionValue = $this->input->string('collection_id');
		$collectionId    = $this->input->collectionId();
		$status          = $this->input->status(
			$this->input->string('status'),
			(string) $item['status']
		);

		if ($collectionValue !== '' && $collectionId === null) {
			return $this->backWithErrors([
				'collection_id' => 'Please select a valid collection.',
			]);
		}

		if ($status !== 'draft' && $collectionId === null) {
			return $this->backWithErrors([
				'collection_id' => 'A valid collection is required.',
			]);
		}

		$submittedMetadata = $this->request->getPost('metadata') ?? [];

		if (! is_array($submittedMetadata)) {
			return $this->backWithErrors([
				'metadata' => 'Format metadata tidak valid.',
			]);
		}

		$preparedMetadata = $this->metadataService->prepare(
			$selectedSchema,
			$submittedMetadata,
			$this->metadataService->decode($item['metadata'] ?? null),
			$status !== 'draft',
			$allowInactiveSchema
		);

		if ($preparedMetadata['errors'] !== []) {
			return $this->backWithErrors($preparedMetadata['errors']);
		}

		$tags = $this->input->tagIds();

		if (isset($tags['errors'])) {
			return $this->backWithErrors($tags['errors']);
		}

		$data = $this->itemFields(
			$collectionId,
			$owner['owner_id'],
			$status,
			$selectedSchema,
			$preparedMetadata,
			$item
		);

		// Only lock managers may change the lock; others keep it untouched.
		if ($this->policy->canLock()) {
			$data['is_locked'] = (bool) $this->request->getPost('is_locked');
		}

		$failure = $this->saveFailure(
			$this->writer->update($id, $data, $tags['tag_ids'])
		);

		if ($failure !== null) {
			return $failure;
		}

		$outcome = $this->thumbnailManager->apply(
			$id,
			$this->request->getFile('cover'),
			(int) $this->request->getPost('library_file_id'),
			$this->request->getPost('remove_cover') === '1'
		);

		$redirect = $outcome['redirect'] === 'back'
			? redirect()->back()
			: redirect()->route('dashboard.items.index');

		return $redirect->with($outcome['level'], $outcome['message']);
	}

	// Delete
	public function delete(int $id): RedirectResponse
	{
		$this->policy->authorize('items.delete');

		$model = new ItemModel();
		$item = $model->find($id);

		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$this->policy->authorizeView($item);

		if (! $model->delete($id)) {
			return redirect()
				->back()
				->with('error', 'Failed to delete item.');
		}

		return redirect()
			->route('dashboard.items.index')
			->with('success', 'Item deleted.');
	}

	// Restore
	public function restore(int $id): RedirectResponse
	{
		$this->policy->authorize('items.restore');

		$model = new ItemModel();

		$item = $model
			->withDeleted()
			->find($id);

		if ($item === null || $item['deleted_at'] === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$this->policy->authorizeView($item);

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

		return redirect()
			->route('dashboard.items.index')
			->with('success', 'Item restored.');
	}

	// Bulk
	public function bulk(): RedirectResponse
	{
		$this->policy->authorize('items.bulk');

		$outcome = $this->bulkActions->run(
			$this->input->string('action'),
			$this->request->getPost('items')
		);

		return redirect()
			->back()
			->with($outcome['level'], $outcome['message']);
	}

	// Force Delete
	public function forceDelete(int $id): RedirectResponse
	{
		$this->policy->authorize('items.force_delete');

		if (! $this->bulkActions->purgeTrashed($id)) {
			return redirect()
				->back()
				->with('error', 'Item not found in trash or deletion failed.');
		}

		return redirect()
			->back()
			->with('success', 'Item permanently deleted.');
	}

}