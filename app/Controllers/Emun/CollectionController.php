<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

use App\Models\CollectionModel;
use App\Models\ItemModel;

use CodeIgniter\Exceptions\PageNotFoundException;

class CollectionController extends BaseController
{
	public function show(string $slug)
	{
		
		$collectionModel = new CollectionModel();
		$itemModel = new ItemModel();

		$collection = $collectionModel
			->where('slug', $slug)
			->where('visibility', 'public')
			->first();

		if ($collection === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$items = $itemModel
			->where('collection_id', $collection['id'])
			->where('status', 'published')
			->orderBy('item_date', 'DESC')
			->orderBy('title', 'ASC')
			->findAll();

		helper('theme');

		return view(theme_view('section'),
			[
				'pageTitle' => $collection['name'],
				'collection' => $collection,
				'items'      => $items,
			]
		);

	}
}
