<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Models\CollectionModel;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class ItemController extends BaseController
{
	public function show(string $identifier)
	{
		$itemModel		 = new ItemModel();
		$collectionModel = new CollectionModel();
		$fileModel		 = new ItemFileModel();

		// Lookup by slug first
		$item = $itemModel
			->where('slug', $identifier)
			->where('status', 'published')
			->first();

		$foundByUlid = false;

		// Fallback to ULID
		if ($item === null) {
			$item = $itemModel
				->where('ulid', $identifier)
				->where('status', 'published')
				->first();

			$foundByUlid = $item !== null;
		}

		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$collection = $collectionModel
			->where('id', $item['collection_id'])
			->where('visibility', 'public')
			->first();

		if ($collection === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		// Canonical redirect
		if ($foundByUlid) {
			return redirect()->route(
				'emun.items.show',
				[$item['slug']]
			);
		}

		$files = $fileModel
			->where('item_id', $item['id'])
			->orderBy('id', 'ASC')
			->findAll();

		return view('emun/items/show', [
			'item'       => $item,
			'collection' => $collection,
			'files'      => $files,
		]);
	}
}