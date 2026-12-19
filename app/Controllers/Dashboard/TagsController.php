<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use App\Libraries\Tags\TagService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;
use Throwable;
use CodeIgniter\Exceptions\PageNotFoundException;

class TagsController extends BaseController
{
	protected TagService $tagService;

	public function __construct()
	{
		$this->tagService = service('tags');
	}

	/**
	 * Display the tag management list.
	 */
	public function index(): string
	{
		$keyword = $this->request->getGet('q');

		$keyword = is_string($keyword)
			? trim($keyword)
			: '';

		return view('dashboard/tags/index', [
			'tags'    => $this->tagService->getAllTags($keyword),
			'keyword' => $keyword,
		]);
	}

	/**
	 * Tag name suggestions for the item form, as a JSON list of strings.
	 */
	public function search(): ResponseInterface
	{
		$query = $this->request->getGet('q');

		$names = is_string($query)
			? $this->tagService->suggestTagNames(mb_substr($query, 0, 100))
			: [];

		return $this->response
			->setHeader('Cache-Control', 'no-store')
			->setJSON($names);
	}

	/**
	 * Display the create tag form.
	 */
	public function create(): string
	{
		return view('dashboard/tags/create');
	}

	/**
	 * Store a new tag.
	 */
	public function store(): RedirectResponse
	{
		$name = $this->request->getPost('name');

		if (! is_string($name)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'name' => 'Tag name is required.',
				]);
		}

		try {
			$this->tagService->createTag($name);
		} catch (InvalidArgumentException $e) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'name' => $e->getMessage(),
				]);
		} catch (Throwable $e) {
			log_message(
				'error',
				'Failed to create tag: {message}',
				['message' => $e->getMessage()]
			);

			return redirect()
				->back()
				->withInput()
				->with('error', 'Failed to create tag. Please try again.');
		}

		return redirect()
			->route('dashboard.tags.index')
			->with('success', 'Tag created.');
	}

	/**
	 * Display the edit tag form.
	 */
	public function edit(int $id): string
	{
		$tag = $this->tagService->getTagById($id);

		if ($tag === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		return view('dashboard/tags/edit', [
			'tag' => $tag,
		]);
	}

	/**
	 * Update an existing tag.
	 */
	public function update(int $id): RedirectResponse
	{
		$tag = $this->tagService->getTagById($id);

		if ($tag === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$name = $this->request->getPost('name');

		if (! is_string($name)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'name' => 'Tag name is required.',
				]);
		}

		try {
			$this->tagService->updateTag($id, $name);
		} catch (InvalidArgumentException $e) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'name' => $e->getMessage(),
				]);
		} catch (Throwable $e) {
			log_message(
				'error',
				'Failed to update tag {tagId}: {message}',
				[
					'tagId'   => $id,
					'message' => $e->getMessage(),
				]
			);

			return redirect()
				->back()
				->withInput()
				->with('error', 'Failed to update tag. Please try again.');
		}

		return redirect()
			->route('dashboard.tags.index')
			->with('success', 'Tag updated.');
	}

	/**
	 * Delete an existing tag.
	 */
	public function delete(int $id): RedirectResponse
	{
		try {
			$deleted = $this->tagService->deleteTag($id);

			if (! $deleted) {
				throw PageNotFoundException::forPageNotFound();
			}
		} catch (PageNotFoundException $e) {
			throw $e;
		} catch (Throwable $e) {
			log_message(
				'error',
				'Failed to delete tag {tagId}: {message}',
				[
					'tagId'   => $id,
					'message' => $e->getMessage(),
				]
			);

			return redirect()
				->route('dashboard.tags.index')
				->with('error', 'Failed to delete tag. Please try again.');
		}

		return redirect()
			->route('dashboard.tags.index')
			->with('success', 'Tag deleted.');
	}

}
