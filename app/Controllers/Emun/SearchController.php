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
		$q = $this->request->getGet('q');
		$sort = $this->request->getGet('sort');

		$keyword = is_string($q)
			? mb_substr(trim($q), 0, 100)
			: '';

		$collectionValue = $this->request->getGet('collection');

		$collectionId = (int) (
			is_string($collectionValue)
				? $collectionValue
				: 0
		);

		$sort = is_string($sort) ? trim($sort) : '';

		$itemModel = new ItemModel();
		$collectionModel = new CollectionModel();

		$builder = $itemModel
			->select([
				'items.id',
				'items.ulid',
				'items.slug',
				'items.title',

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
			$db = db_connect();

			$metadataCastType = $db->DBDriver === 'Postgre'
				? 'TEXT'
				: 'CHAR';

			$builder
				->groupStart()
					->like('items.title', $keyword, 'both', null, true)

					->orLike('collections.name', $keyword, 'both', null, true)

					->orWhere(
						'LOWER(CAST(items.metadata AS ' . $metadataCastType . ')) LIKE',
						'%' . mb_strtolower($keyword) . '%'
					)

					// Search by tag name without duplicating items.
					->orWhereIn('items.id', static function ($subquery) use ($keyword) {
						$subquery
							->select('item_tags.item_id')
							->from('item_tags')
							->join(
								'tags',
								'tags.id = item_tags.tag_id'
							)
							->like('tags.name', $keyword, 'both', null, true);
					})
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
				$builder->orderBy('items.created_at', 'ASC');
				break;

			case 'title_asc':
				$builder->orderBy('items.title', 'ASC');
				break;

			case 'title_desc':
				$builder->orderBy('items.title', 'DESC');
				break;

			case 'views':
				$builder->orderBy('item_counters.view_count', 'DESC');
				break;

			case 'downloads':
				$builder->orderBy('item_counters.download_count', 'DESC');
				break;

			default:
				$builder->orderBy('items.created_at', 'DESC');
				break;
		}

		$items = $builder->paginate(config('Emun')->publicItemsPerPage);

		// Attach preferred thumbnails to search results.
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

		return view(theme_view('search'), [
			'pageTitle' => $keyword !== ''
				? 'Search: ' . $keyword
				: 'Search',

			'keyword'      => $keyword,
			'collectionId' => $collectionId,
			'sort'         => $sort,

			'collections' => $collectionModel
				->where('visibility', 'public')
				->orderBy('name', 'ASC')
				->findAll(),

			'items' => $items,
			'pager' => $itemModel->pager,
		]);
	}
}