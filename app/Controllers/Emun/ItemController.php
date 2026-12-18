<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Libraries\Files\FileAccessService;
use App\Libraries\Items\RelatedItemsFinder;
use App\Models\CollectionModel;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use App\Models\ItemCounterModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class ItemController extends BaseController
{
	public function show(string $identifier)
	{
		$itemModel = new ItemModel();
		$collectionModel = new CollectionModel();
		$fileModel = new ItemFileModel();

		// Lookup by slug first.
		$item = $itemModel
			->where('slug', $identifier)
			->where('status', 'published')
			->first();

		$foundByUlid = false;

		// Fallback to ULID.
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

		// Canonical redirect.
		if ($foundByUlid) {
			return redirect()->route(
				'emun.items.show',
				[$item['slug']]
			)->setStatusCode(301);
		}

		// Public thumbnail only; private and authenticated ones are never shown here.
		$thumbnail = $fileModel->findPublicThumbnail(
			(int) $item['id']
		);

		// Original and attachment remain PHP-delivered downloads.
		$files = $fileModel
			->where('item_id', $item['id'])
			->whereIn('kind', ItemFileModel::PUBLIC_KINDS)
			->orderBy('id', 'ASC')
			->findAll();

		// Per-file state for themes: allow | login | deny.
		$access = new FileAccessService();

		foreach ($files as &$publicFile) {
			$publicFile['access_state'] = $access->decidePublic(
				$publicFile,
				$item,
				$collection
			);
		}

		unset($publicFile);

		$counterModel = new ItemCounterModel();

		$sessionKey = 'viewed_item_' . $item['id'];

		if (! session($sessionKey)) {
			$counterModel->incrementView((int) $item['id']);

			session()->setTempdata($sessionKey, 1, DAY);
		}

		$counter = $counterModel->find((int) $item['id']);

		// Load tags only after public item and collection access checks.
		$tags = service('tags')->getItemTags((int) $item['id']);

		// Reuse the loaded tags: no extra query for the tag IDs.
		$relatedItems = (new RelatedItemsFinder())->find(
			$item,
			array_map('intval', array_column($tags, 'id')),
			config('Emun')->relatedItemsLimit
		);

		helper(['theme', 'site']);

		return view(theme_view('page'), [
			'pageTitle'  => $item['title'],
			'seo'        => site_item_og($item, $thumbnail),
			'item'       => $item,
			'collection' => $collection,
			'thumbnail'  => $thumbnail,
			'files'      => $files,
			'counter'    => $counter,
			'tags'         => $tags,
			'relatedItems' => $relatedItems,
		]);
	}
}