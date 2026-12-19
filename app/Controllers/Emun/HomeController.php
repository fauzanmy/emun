<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Libraries\Cache\GuestPageCache;
use App\Models\CollectionModel;
use App\Models\ItemFileModel;
use App\Models\ItemModel;

class HomeController extends BaseController
{
	public function index()
	{
		$showCollections = (bool) setting('Site.showCollections');
		$showRecentItems = (bool) setting('Site.showRecentItems');
		$showSearchForm  = (bool) setting('Site.showSearchForm');

		helper('theme');

		GuestPageCache::allow();

		// A section that is switched off runs no query at all.
		return view(theme_view('home'), [
			'pageTitle'       => null,
			'collections'     => $showCollections ? $this->collections() : [],
			'recentItems'     => $showRecentItems ? $this->recentItems() : [],
			'showCollections' => $showCollections,
			'showRecentItems' => $showRecentItems,
			'showSearchForm'  => $showSearchForm,
		]);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function collections(): array
	{
		return (new CollectionModel())
			->select('collections.*, COUNT(items.id) AS item_count')
			->join(
				'items',
				'items.collection_id = collections.id
				AND items.status = \'published\'
				AND items.deleted_at IS NULL',
				'left'
			)
			->where('collections.visibility', 'public')
			->groupBy('collections.id')
			->orderBy('collections.name', 'ASC')
			->findAll();
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function recentItems(): array
	{
		$itemModel = new ItemModel();

		$limit = max(
			1,
			min(50, (int) (setting('Site.recentItems') ?? 6))
		);

		$builder = $itemModel
			->select([
				'items.id',
				'items.ulid',
				'items.slug',
				'items.title',
				'items.item_type',
				'items.created_at',
				'collections.name AS collection_name',
				'collections.slug AS collection_slug',
			])
			->join(
				'collections',
				'collections.id = items.collection_id'
			)
			->where('collections.deleted_at', null);

		$itemModel->scopePublic($builder);

		$recentItems = $builder
			->orderBy('items.created_at', 'DESC')
			->findAll($limit);

		if ($recentItems !== []) {
			$thumbnails = (new ItemFileModel())
				->findPublicThumbnails(array_column($recentItems, 'id'));

			foreach ($recentItems as &$item) {
				$item['thumbnail'] = $thumbnails[(int) $item['id']] ?? null;
			}

			unset($item);
		}

		return $recentItems;
	}
}