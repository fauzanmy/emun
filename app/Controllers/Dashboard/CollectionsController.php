<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use App\Models\CollectionModel;
use App\Libraries\ItemFileUploader;
use App\Models\ItemModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

class CollectionsController extends BaseController
{
	protected CollectionModel $model;

	private const MAX_HIERARCHY_DEPTH = 4;

	public function __construct()
	{
		$this->model = new CollectionModel();
	}

	/**
	 * Read and validate parent_id from POST.
	 *
	 * An empty value means root collection.
	 *
	 * @return array{valid: bool, id: ?int}
	 */
	private function postParentId(): array
	{
		$value = $this->request->getPost('parent_id');

		if ($value === null || (is_string($value) && trim($value) === '')) {
			return [
				'valid' => true,
				'id'    => null,
			];
		}

		if (! is_string($value) || ! ctype_digit($value)) {
			return [
				'valid' => false,
				'id'    => null,
			];
		}

		$parentId = filter_var($value, FILTER_VALIDATE_INT);

		if ($parentId === false || $parentId < 1) {
			return [
				'valid' => false,
				'id'    => null,
			];
		}

		return [
			'valid' => true,
			'id'    => $parentId,
		];
	}

	/**
	 * A parent is valid when it exists (not soft-deleted),
	 * does not create a circular hierarchy, and the resulting
	 * subtree stays within the maximum hierarchy depth.
	 */
	private function isValidParent(
		?int $parentId,
		?int $selfId,
		int $subtreeHeight = 1
	): bool {
		$seen    = [];
		$current = $parentId;
		$depth   = 1;

		while ($current !== null) {
			if (
				$current === $selfId
				|| isset($seen[$current])
			) {
				return false;
			}

			$seen[$current] = true;

			$row = $this->model
				->select('id, parent_id')
				->find($current);

			if ($row === null) {
				return false;
			}

			$current = $row['parent_id'] !== null
				? (int) $row['parent_id']
				: null;

			$depth++;
		}

		return ($depth + $subtreeHeight - 1)
			<= self::MAX_HIERARCHY_DEPTH;
	}

	public function index(): string
	{
		return view('dashboard/collections/index', [
			'collections' => $this->model->findAll(),
		]);
	}

	// Create
	public function create(): string
	{
		return view('dashboard/collections/create', [
			'collections' => $this->model->findAll(),
		]);
	}

	// Store / Save
	public function store(): RedirectResponse
	{
		$name = $this->request->getPost('name');

		// Validate name before generating slug.
		if (! is_string($name) || trim($name) === '') {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'name' => 'Collection name is required.',
				]);
		}

		$name = trim($name);

		$parent = $this->postParentId();

		if (! $parent['valid']) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'parent_id' => 'Invalid parent collection.',
				]);
		}

		$parentId = $parent['id'];

		if ($parentId !== null && ! $this->isValidParent($parentId, null)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'parent_id' => 'Invalid parent collection.',
				]);
		}

		$data = [
			'parent_id'   => $parentId,
			'created_by'  => auth()->id(),
			'name'        => $name,
			'slug'        => $this->model->generateUniqueSlug($name),
			'description' => $this->request->getPost('description'),
			'visibility'  => $this->request->getPost('visibility'),
			'sort_order'  => $this->request->getPost('sort_order') ?? 0,
		];

		if (! $this->model->save($data)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->model->errors());
		}

		return redirect()
			->route('dashboard.collections.index')
			->with('success', 'Collection created.');
	}

	// Edit
	public function edit(int $id): string
	{
		$collection = $this->model->find($id);

		if ($collection === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		return view('dashboard/collections/edit', [
			'collection'  => $collection,
			'collections' => $this->model->findAll(),
		]);
	}

	// Update
	public function update(int $id): RedirectResponse
	{
		$collection = $this->model->find($id);

		if ($collection === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$name = $this->request->getPost('name');

		if (! is_string($name) || trim($name) === '') {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'name' => 'Collection name is required.',
				]);
		}

		$name = trim($name);

		$parent = $this->postParentId();

		if (! $parent['valid']) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'parent_id' => 'Invalid parent collection.',
				]);
		}

		$parentId = $parent['id'];

		$subtreeHeight = $this->model->getActiveSubtreeHeight($id);

		if (! $this->isValidParent($parentId, $id, $subtreeHeight)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'parent_id' => 'Invalid parent collection or maximum hierarchy depth exceeded.',
				]);
		}

		$data = [
			'parent_id'   => $parentId,
			'name'        => $name,
			'description' => $this->request->getPost('description'),
			'visibility'  => $this->request->getPost('visibility'),
			'sort_order'  => $this->request->getPost('sort_order') ?? 0,
		];

		$thumbnailVisibilityChanged = (
			$collection['visibility'] === 'public'
		) !== (
			$data['visibility'] === 'public'
		);

		if (! $this->model->update($id, $data)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->model->errors());
		}

		$syncFailed = 0;

		if ($thumbnailVisibilityChanged) {
			// Only published items can be affected by collection visibility.
			// Parent collection visibility is not inherited.
			$itemRows = (new ItemModel())
				->select('id')
				->where('collection_id', $id)
				->where('status', 'published')
				->findAll();

			$uploader = new ItemFileUploader();

			foreach ($itemRows as $itemRow) {
				if (! $uploader->refreshThumbnail((int) $itemRow['id'])) {
					$syncFailed++;
				}
			}
		}

		if ($syncFailed > 0) {
			return redirect()
				->route('dashboard.collections.index')
				->with(
					'warning',
					'Collection updated, but thumbnail synchronization failed for '
					. $syncFailed
					. ' item(s). Please check the application log.'
				);
		}

		return redirect()
			->route('dashboard.collections.index')
			->with('success', 'Collection updated.');
		}

	// Delete
	public function delete(int $id): RedirectResponse
	{
		$collection = $this->model->find($id);

		if ($collection === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		// Prevent deletion when active items exist.
		if ($this->model->hasActiveItems($id)) {
			return redirect()
				->route('dashboard.collections.index')
				->with('error', 'Cannot delete collection because it still contains active items.');
		}

		// Prevent deletion when active child collections exist.
		if ($this->model->hasActiveChildren($id)) {
			return redirect()
				->route('dashboard.collections.index')
				->with('error', 'Cannot delete collection because it still contains child collections.');
		}

		if (! $this->model->delete($id)) {
			return redirect()
				->route('dashboard.collections.index')
				->with('error', 'Failed to delete collection.');
		}

		return redirect()
			->route('dashboard.collections.index')
			->with('success', 'Collection deleted.');
	}
	
}