<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

use App\Models\CollectionModel;
use App\Models\ItemModel;
use App\Models\ItemFileModel;

use CodeIgniter\Exceptions\PageNotFoundException;

class CollectionController extends BaseController
{
	/**
	 * --------------------------------------------------------------------------
	 * Show Collection
	 * --------------------------------------------------------------------------
	 *
	 * Displays a collection and its associated items based on the provided slug.
	 * Only public collections and published items are shown.
	 *
	 * @param string $slug The unique identifier for the collection
	 * @return mixed View response with collection and items data
	 */
	public function show(string $slug)
	{
		// Initialize models for collection and item data
		$collectionModel = new CollectionModel();
		$itemModel = new ItemModel();

		// Retrieve the collection by slug with public visibility filter
		$collection = $collectionModel
			->where('slug', $slug)
			->where('visibility', 'public')
			->first();

		// Check if collection exists, throw 404 if not found
		if ($collection === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		// Retrieve all published items belonging to this collection
		// Ordered by item_date (descending) then by title (ascending)
		$items = $itemModel
			->where('collection_id', $collection['id'])
			->where('status', 'published')
			->orderBy('item_date', 'DESC')
			->orderBy('title', 'ASC')
			->findAll();
		
		// Get thumbnails for collection items in one query.
		if ($items !== []) {
			$itemIds = array_column($items, 'id');

			$thumbnailFiles = (new ItemFileModel())
				->whereIn('item_id', $itemIds)
				->where('kind', 'thumbnail')
				->orderBy('id', 'DESC')
				->findAll();

			$thumbnails = [];

			foreach ($thumbnailFiles as $thumbnail) {
				$itemId = (int) $thumbnail['item_id'];

				// Keep the latest thumbnail for each item.
				if (! isset($thumbnails[$itemId])) {
					$thumbnails[$itemId] = $thumbnail;
				}
			}

			foreach ($items as &$item) {
				$item['thumbnail'] = $thumbnails[(int) $item['id']] ?? null;
			}

			unset($item);
		}

		// Load theme helper for view rendering
		helper('theme');

		// Return view with collection and items data
		return view(theme_view('section'),
			[
				'pageTitle' => $collection['name'],
				'collection' => $collection,
				'items'      => $items,
			]
		);

	}
}
