<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Models\CollectionModel;
use App\Models\ItemModel;
use App\Models\ItemFileModel;

class HomeController extends BaseController
{
	public function index()
	{
		$collectionModel = new CollectionModel();
		$itemModel = new ItemModel();

		$collections = $collectionModel
			->select('collections.*, COUNT(items.id) AS item_count')
			->join(
				'items',
				'items.collection_id = collections.id
				AND items.status = \'published\'',
				'left'
			)
			->where('collections.visibility', 'public')
			->groupBy('collections.id')
			->orderBy('collections.name', 'ASC')
			->findAll();

		$recentItemsLimit = max(
			1,
			min(50, (int) (setting('Site.recentItems') ?? 6))
		);

		$builder = $itemModel
			->select([
				'items.id',
				'items.ulid',
				'items.slug',
				'items.title',
				'items.creator',
				'items.item_type',
				'items.item_date',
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
			->findAll($recentItemsLimit);

		if ($recentItems !== []) {
			$itemIds = array_column($recentItems, 'id');

			$thumbnails = (new ItemFileModel())
				->findPreferredThumbnails($itemIds);

			foreach ($recentItems as &$item) {
				$item['thumbnail'] = $thumbnails[(int) $item['id']] ?? null;
			}

			unset($item);
		}

		helper('theme');

		return view(theme_view('home'), [
			'pageTitle'   => null,
			'collections' => $collections,
			'recentItems' => $recentItems,
		]);
	}
}