<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use App\Models\CollectionModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

class CollectionsController extends BaseController
{
	protected CollectionModel $model;

	public function __construct()
	{
		$this->model = new CollectionModel();
	}

	/**
	 * Read parent_id from POST. Anything that is not a positive integer
	 * string is treated as "no parent".
	 */
	private function postParentId(): ?int
	{
		$value = $this->request->getPost('parent_id');

		if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
			return (int) $value;
		}

		return null;
	}

	/**
	 * A parent is valid when it exists (not soft-deleted) and the chain of
	 * ancestors never loops back to $selfId.
	 */
	private function isValidParent(int $parentId, ?int $selfId): bool
	{
		$seen    = [];
		$current = $parentId;
		$depth   = 0;

		while ($current !== null) {
			if ($current === $selfId || isset($seen[$current]) || ++$depth > 20) {
				return false;
			}

			$seen[$current] = true;

			$row = $this->model->select('id, parent_id')->find($current);

			if ($row === null) {
				return false;
			}

			$current = $row['parent_id'] !== null ? (int) $row['parent_id'] : null;
		}

		return true;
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

		$parentId = $this->postParentId();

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

		$parentId = $this->postParentId();

		if ($parentId !== null && ! $this->isValidParent($parentId, $id)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'parent_id' => 'Invalid parent collection.',
				]);
		}

		$data = [
			'parent_id'   => $parentId,
			'name'        => $this->request->getPost('name'),
			'description' => $this->request->getPost('description'),
			'visibility'  => $this->request->getPost('visibility'),
			'sort_order'  => $this->request->getPost('sort_order') ?? 0,
		];

		if (! $this->model->update($id, $data)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->model->errors());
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

		$this->model->delete($id);

		return redirect()
			->route('dashboard.collections.index')
			->with('success', 'Collection deleted.');
	}
}