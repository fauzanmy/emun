<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Models\CollectionModel;
use App\Models\ItemModel;

class SearchController extends BaseController
{
	public function index()
	{
		$keyword      = trim((string) $this->request->getGet('q'));
		$collectionId = (int) $this->request->getGet('collection');
		$sort         = trim((string) $this->request->getGet('sort'));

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

		helper('theme');

		return view(theme_view('search'), [
			'pageTitle'	   => $keyword !== '' ? 'Search: ' . $keyword : 'Search',
			'keyword'      => $keyword,
			'collectionId' => $collectionId,
			'sort'         => $sort,

			'collections'  => $collectionModel->findAll(),

			'items'        => $items,
			'pager'        => $itemModel->pager,
		]);
	}
}