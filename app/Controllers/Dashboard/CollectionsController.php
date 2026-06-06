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
        $data = [
            'parent_id'   => $this->request->getPost('parent_id') ?: null,
            'created_by'  => auth()->id(),
            'name'        => $this->request->getPost('name'),
            'slug'        => $this->model->generateUniqueSlug(
                $this->request->getPost('name')
            ),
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

        $data = [
            'parent_id'   => $this->request->getPost('parent_id') ?: null,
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