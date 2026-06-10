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

use Config\MetadataProfiles;

class ItemController extends BaseController
{

	protected ItemModel $itemModel;
	protected CollectionModel $collectionModel;

	protected array $metadataProfiles = [
		'general'  => 'General',
		'document' => 'Document',
		'thesis'   => 'Thesis',
		'book'     => 'Book',
		'photo'    => 'Photo',
		'video'    => 'Video',
		'dataset'  => 'Dataset',
	];

	public function __construct()
	{
		$this->itemModel = new ItemModel();
		$this->collectionModel = new CollectionModel();
	}

	private function resolveMetadataProfile(?string $profile, string $fallback = 'general'): string
	{
		if ($profile !== null && array_key_exists($profile, $this->metadataProfiles)) {
			return $profile;
		}

		if (array_key_exists($fallback, $this->metadataProfiles)) {
			return $fallback;
		}

		return 'general';
	}

	/**
	 * Keep only metadata fields allowed by the selected profile.
	 *
	 * @return array<string, mixed>
	 */
	private function collectMetadata(string $profile): array
	{
		$config = config(MetadataProfiles::class);
		$submittedMetadata = $this->request->getPost('metadata') ?? [];

		if (! is_array($submittedMetadata)) {
			return [];
		}

		$fields = $config->profiles[$profile] ?? [];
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
		$items = $this->itemModel
			->select('items.*, collections.name AS collection_name')
			->join('collections', 'collections.id = items.collection_id')
			->paginate(20);

		return view('dashboard/items/index', [
			'items' => $items,
			'pager' => $this->itemModel->pager,
		]);
	}

	// Create
	public function create(): string
	{
		$config = config(MetadataProfiles::class);

		$selectedProfile = $this->resolveMetadataProfile(
			$this->request->getGet('profile')
		);

		return view('dashboard/items/create', [
			'collections'      => $this->collectionModel->findAll(),
			'metadataProfiles' => $this->metadataProfiles,
			'profileFields'    => $config->profiles,
			'selectedProfile'  => $selectedProfile,
		]);
	}

	// Store
	public function store(): RedirectResponse
	{
		$selectedProfile = $this->resolveMetadataProfile(
			$this->request->getPost('metadata_profile')
		);
		$metadata = $this->collectMetadata($selectedProfile);

		$data = [
			'ulid'            	=> generate_ulid(),
			'collection_id'   	=> $this->request->getPost('collection_id'),
			'uploaded_by'     	=> auth()->id(),
			'title'           	=> $this->request->getPost('title'),
			'item_type'       	=> $this->request->getPost('item_type'),
			'item_date'       	=> $this->request->getPost('item_date'),
			'status'          	=> $this->request->getPost('status'),
			'creator'         	=> $this->request->getPost('creator'),
			'metadata_profile'	=> $selectedProfile,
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

		$config = config(MetadataProfiles::class);

		if (! $item) {
			throw PageNotFoundException::forPageNotFound();
		}

		$selectedProfile = $this->request->getGet(
    		'profile'
		);
		$selectedProfile = $this->resolveMetadataProfile(
			$selectedProfile,
			$item['metadata_profile'] ?? 'general'
		);

		return view('dashboard/items/edit', [
			'item'             => $item,
			'collections'      => $this->collectionModel->findAll(),
			'metadataProfiles' => $this->metadataProfiles,
			'profileFields'    => $config->profiles,
			'selectedProfile'  => $selectedProfile,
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

		$selectedProfile = $this->resolveMetadataProfile(
			$this->request->getPost('metadata_profile'),
			$item['metadata_profile'] ?? 'general'
		);
		$metadata = $this->collectMetadata($selectedProfile);

		$data = [
			'collection_id'    => $this->request->getPost('collection_id'),
			'title'            => $this->request->getPost('title'),
			'item_type'        => $this->request->getPost('item_type'),
			'item_date'        => $this->request->getPost('item_date'),
			'status'           => $this->request->getPost('status'),
			'creator'          => $this->request->getPost('creator'),
			'metadata_profile' => $selectedProfile,
			'metadata'			=> json_encode($metadata, JSON_UNESCAPED_UNICODE),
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
}
