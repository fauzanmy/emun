<?php

declare(strict_types=1);

namespace App\Libraries\Items;

use App\Models\ItemModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Pager\Pager;

/**
 * Builds the dashboard item list: access scope, filters, search,
 * sorting, pagination and the All/Trash counters.
 *
 * Every query uses its own ItemModel instance so builder state is
 * never shared between the list and the counters.
 */
final class ItemListQuery
{
	public const PER_PAGE = 20;

	private ItemPolicy $policy;

	public function __construct(?ItemPolicy $policy = null)
	{
		$this->policy = $policy ?? new ItemPolicy();
	}

	/**
	 * Return one page of items with their collection name.
	 *
	 * @return array{items: list<array<string, mixed>>, pager: Pager}
	 *
	 * @throws PageNotFoundException When the user may not view any item.
	 */
	public function paginate(ItemListFilters $filters, int $perPage = self::PER_PAGE): array
	{
		$model = new ItemModel();

		if (! $this->policy->scopeViewable($model, 'items.owner_id')) {
			throw PageNotFoundException::forPageNotFound();
		}

		if ($filters->isTrashView()) {
			$model->onlyDeleted();
		}

		$model
			->select('items.*, collections.name AS collection_name')
			->join(
				'collections',
				'collections.id = items.collection_id',
				'left'
			);

		if ($filters->collectionId > 0) {
			$model->where('items.collection_id', $filters->collectionId);
		}

		$status = $filters->statusFilter();

		if ($status !== null) {
			$model->where('items.status', $status);
		}

		if ($filters->keyword !== '') {
			// PostgreSQL has no LIKE for JSON columns, and its LIKE is case-sensitive.
			$castType = $model->db->DBDriver === 'Postgre' ? 'TEXT' : 'CHAR';

			$model
				->groupStart()
					->like('items.title', $filters->keyword, 'both', null, true)
					->orLike('collections.name', $filters->keyword, 'both', null, true)
					->orWhere(
						'LOWER(CAST(items.metadata AS ' . $castType . ')) LIKE',
						'%' . mb_strtolower($filters->keyword) . '%'
					)
				->groupEnd();
		}

		$this->applySort($model, $filters);

		$items = $model->paginate($perPage);

		return [
			'items' => $items,
			'pager' => $model->pager,
		];
	}

	/**
	 * Count the items in scope, outside and inside the trash.
	 *
	 * @return array{all: int, trash: int}
	 *
	 * @throws PageNotFoundException When the user may not view any item.
	 */
	public function counts(): array
	{
		$allModel   = new ItemModel();
		$trashModel = new ItemModel();

		if (
			! $this->policy->scopeViewable($allModel)
			|| ! $this->policy->scopeViewable($trashModel)
		) {
			throw PageNotFoundException::forPageNotFound();
		}

		return [
			'all'   => $allModel->countAllResults(),
			'trash' => $trashModel->onlyDeleted()->countAllResults(),
		];
	}

	private function applySort(ItemModel $model, ItemListFilters $filters): void
	{
		match ($filters->sort) {
			'oldest'     => $model->orderBy('items.created_at', 'ASC'),
			'title_asc'  => $model->orderBy('items.title', 'ASC'),
			'title_desc' => $model->orderBy('items.title', 'DESC'),
			default      => $model->orderBy(
				$filters->isTrashView() ? 'items.deleted_at' : 'items.created_at',
				'DESC'
			),
		};
	}
}
