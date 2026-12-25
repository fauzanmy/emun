<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use App\Libraries\Media\MediaGallery;
use App\Libraries\Thumbnails\ThumbnailService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use Throwable;

/**
 * Media Gallery: the thumbnail assets the user may see.
 *
 * The Gallery has no upload of its own. Thumbnails are uploaded from an
 * item; this page lists, inspects, changes the visibility of and deletes
 * them.
 */
class MediaController extends BaseController
{
	private const PER_PAGE = 30;

	public function index(): string
	{
		return view('dashboard/media/index', $this->catalog() + ['selectable' => false]);
	}

	/**
	 * Catalog fragment loaded into the picker dialog on the item edit page.
	 */
	public function picker(): string
	{
		return view('dashboard/media/picker', $this->catalog() + ['selectable' => true]);
	}

	public function show(int $id): string
	{
		return view('dashboard/media/show', ['asset' => $this->visibleAsset($id)]);
	}

	public function updateAccess(int $id): RedirectResponse
	{
		$asset = $this->manageableAsset($id);

		if ($asset['locked']) {
			return $this->refuseLocked($id);
		}

		$access = $this->request->getPost('access');

		if (! is_string($access) || ! in_array($access, ['public', 'authenticated', 'private'], true)) {
			return redirect()->back()->with('error', 'Choose a valid visibility.');
		}

		try {
			(new ThumbnailService())->setAccess($asset['path'], $access);
		} catch (Throwable $e) {
			log_message('error', 'Thumbnail visibility change failed: {message}', ['message' => $e->getMessage()]);

			return redirect()->back()->with('error', 'The visibility could not be changed. Nothing was changed.');
		}

		return redirect()->route('dashboard.media.show', [$id])->with('success', 'Visibility updated.');
	}

	public function delete(int $id): RedirectResponse
	{
		$asset = $this->manageableAsset($id);

		if ($asset['locked']) {
			return $this->refuseLocked($id);
		}

		try {
			(new ThumbnailService())->deleteAsset($asset['path']);
		} catch (Throwable $e) {
			log_message('error', 'Thumbnail delete failed: {message}', ['message' => $e->getMessage()]);

			return redirect()->back()->with('error', 'The thumbnail could not be deleted.');
		}

		return redirect()->route('dashboard.media.index')->with('success', 'Thumbnail deleted. Original files were not touched.');
	}

	private function refuseLocked(int $id): RedirectResponse
	{
		return redirect()->route('dashboard.media.show', [$id])
			->with('error', 'A locked item uses this thumbnail, so it cannot be changed or deleted.');
	}

	/**
	 * @return array{media: list<array<string, mixed>>, pager: \CodeIgniter\Pager\Pager, keyword: string}
	 */
	private function catalog(): array
	{
		$keyword = $this->request->getGet('q');
		$keyword = is_string($keyword) ? trim($keyword) : '';

		return (new MediaGallery())->page(auth()->user(), $keyword, self::PER_PAGE) + ['keyword' => $keyword];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function visibleAsset(int $id): array
	{
		$asset = (new MediaGallery())->find($id, auth()->user());

		if ($asset === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		return $asset;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function manageableAsset(int $id): array
	{
		$asset = $this->visibleAsset($id);

		if (! $asset['can_manage']) {
			throw PageNotFoundException::forPageNotFound();
		}

		return $asset;
	}
}
