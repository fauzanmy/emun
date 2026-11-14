<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Models\CollectionModel;
use App\Models\ItemModel;
use App\Models\ItemFileModel;

class SearchController extends BaseController
{
	public function index()
	{
		$q    = $this->request->getGet('q');
		$sort = $this->request->getGet('sort');

		$keyword      = is_string($q) ? mb_substr(trim($q), 0, 100) : '';
		$collectionId = (int) (is_string($this->request->getGet('collection'))
			? $this->request->getGet('collection')
			: 0);
		$sort         = is_string($sort) ? trim($sort) : '';

		$itemModel = new ItemModel();

		$collectionModel = new CollectionModel();

		$builder = $itemModel
			->select([
				'items.id',
				'items.ulid',
				'items.slug',
				'items.title',
				'items.creator',
				'items.metadata',
				'items.created_at',

				'collections.name AS collection_name',
				'collections.slug AS collection_slug',

				'item_counters.view_count',
				'item_counters.download_count',
			])
			->join(
				'collections',
				'collections.id = items.collection_id'
			)
			->join(
				'item_counters',
				'item_counters.item_id = items.id',
				'left'
			);

			$itemModel->scopePublic($builder);

		/*
		|--------------------------------------------------------------------------
		| Search Keyword
		|--------------------------------------------------------------------------
		*/

		if ($keyword !== '') {
			$builder
				->groupStart()
					->like('items.title', $keyword)
					->orLike('items.creator', $keyword)
					->orLike('collections.name', $keyword)
					->orWhere(
						"LOWER(CAST(items.metadata AS CHAR)) LIKE",
						'%' . strtolower($keyword) . '%'
					)
				->groupEnd();
		}

		/*
		|--------------------------------------------------------------------------
		| Filter Collection
		|--------------------------------------------------------------------------
		*/

		if ($collectionId > 0) {
			$builder->where(
				'items.collection_id',
				$collectionId
			);
		}

		/*
		|--------------------------------------------------------------------------
		| Sorting
		|--------------------------------------------------------------------------
		*/

		switch ($sort) {

			case 'oldest':
				$builder->orderBy(
					'items.created_at',
					'ASC'
				);
				break;

			case 'title_asc':
				$builder->orderBy(
					'items.title',
					'ASC'
				);
				break;

			case 'title_desc':
				$builder->orderBy(
					'items.title',
					'DESC'
				);
				break;

			case 'views':
				$builder->orderBy(
					'item_counters.view_count',
					'DESC'
				);
				break;

			case 'downloads':
				$builder->orderBy(
					'item_counters.download_count',
					'DESC'
				);
				break;

			default:
				$builder->orderBy(
					'items.created_at',
					'DESC'
				);
				break;
		}

		$items = $builder->paginate(12);

		// Get thumbnails for search results in one query.
		if ($items !== []) {
			$itemIds = array_column($items, 'id');

			$thumbnailFiles = (new ItemFileModel())
				->whereIn('item_id', $itemIds)
				->whereIn('kind', ['preview', 'thumbnail'])
				->orderBy('id', 'DESC')
				->findAll();

			$thumbnails = [];

			foreach ($thumbnailFiles as $thumbnail) {
				$itemId = (int) $thumbnail['item_id'];

				if (! isset($thumbnails[$itemId])) {
					$thumbnails[$itemId] = $thumbnail;
				}
			}

			foreach ($items as &$item) {
				$item['thumbnail'] = $thumbnails[(int) $item['id']] ?? null;
			}

			unset($item);
		}

		helper('theme');

		return view(theme_view('search'), [
			'pageTitle'	   => $keyword !== '' ? 'Search: ' . $keyword : 'Search',
			'keyword'      => $keyword,
			'collectionId' => $collectionId,
			'sort'         => $sort,

			'collections'  => $collectionModel
				->where('visibility', 'public')
				->orderBy('name', 'ASC')
				->findAll(),

			'items'        => $items,
			'pager'        => $itemModel->pager,
		]);
	}
}