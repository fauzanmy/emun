<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Libraries\Cache\GuestPageCache;
use App\Models\CollectionModel;
use App\Models\ItemModel;
use App\Models\ItemFileModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class CollectionController extends BaseController
{
	/**
	 * Display a collection the visitor may read and its published items.
	 */
	public function show(string $slug)
	{
		$collectionModel = new CollectionModel();
		$itemModel = new ItemModel();

		$collection = $collectionModel
			->where('slug', $slug)
			->whereReadable()
			->first();

		if ($collection === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$builder = $itemModel
			->select('items.*')
			->join(
				'collections',
				'collections.id = items.collection_id',
				'inner'
			)
			->where('items.collection_id', $collection['id']);

		// Apply the same visibility rules as other listings.
		$itemModel->scopeVisible($builder);

		$items = $builder
			->orderBy('items.created_at', 'DESC')
			->orderBy('items.title', 'ASC')
			->paginate(config('Emun')->publicItemsPerPage);

		if ($items !== []) {
			$itemIds = array_column($items, 'id');

			$thumbnails = (new ItemFileModel())
				->findPublicThumbnails($itemIds);

			foreach ($items as &$item) {
				$item['thumbnail'] = $thumbnails[(int) $item['id']] ?? null;
			}

			unset($item);
		}

		helper('theme');

		if ($collection['slug'] === $slug) {
			GuestPageCache::allow(null, $itemModel->pager->getPageCount());
		}

		return view(theme_view('section'), [
			'pageTitle'  => $collection['name'],
			'collection' => $collection,
			'items'      => $items,
			'pager'      => $itemModel->pager,
		]);
	}
}