<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use App\Models\ItemFileModel;

class MediaController extends BaseController
{
	private const PER_PAGE = 30;

	/**
	 * Media Library catalog page.
	 */
	public function index(): string
	{
		return view('dashboard/media/index', $this->catalog() + [
			'selectable' => false,
		]);
	}

	/**
	 * Catalog fragment loaded into the picker dialog on the item edit page.
	 */
	public function picker(): string
	{
		return view('dashboard/media/picker', $this->catalog() + [
			'selectable' => true,
		]);
	}

	/**
	 * One entry per physical object, scoped to what the user may manage.
	 *
	 * @return array{
	 *     media: array<int, array<string, mixed>>,
	 *     pager: \CodeIgniter\Pager\Pager,
	 *     keyword: string
	 * }
	 */
	private function catalog(): array
	{
		$user    = auth()->user();
		$keyword = $this->request->getGet('q');
		$keyword = is_string($keyword) ? trim($keyword) : '';

		$model = new ItemFileModel();

		// One row per (disk, path); MIN(id) is the original uploader's record.
		$model
			->select(
				'MIN(item_files.id) AS id, '
				. 'item_files.disk AS disk, item_files.path AS path',
				false
			)
			->join('items', 'items.id = item_files.item_id')
			->manualThumbnailsOnly()
			->where('items.deleted_at', null);

		if (! $user->can('files.manage.all')) {
			$model->where('items.owner_id', auth()->id());
		}

		if ($keyword !== '') {
			$model->like('item_files.original_name', $keyword);
		}

		$groups = $model
			->groupBy('item_files.disk, item_files.path')
			->orderBy('MIN(item_files.id)', 'DESC', false)
			->paginate(self::PER_PAGE);

		$pager = $model->pager;

		$ids = array_map(
			static fn (array $row): int => (int) $row['id'],
			$groups
		);

		$files = [];
		$usage = [];

		if ($ids !== []) {
			$files = (new ItemFileModel())
				->select('item_files.*, items.title AS source_item_title')
				->join('items', 'items.id = item_files.item_id')
				->whereIn('item_files.id', $ids)
				->findAll();

			$usage = (new ItemFileModel())->countObjectReferences($groups);
		}

		$byId  = array_column($files, null, 'id');
		$media = [];

		foreach ($ids as $id) {
			if (! isset($byId[$id])) {
				continue;
			}

			$file     = $byId[$id];
			$metadata = ItemFileModel::decodeMetadata($file['metadata'] ?? null);

			$media[] = [
				'id'                => (int) $file['id'],
				'item_id'           => (int) $file['item_id'],
				'name'              => (string) $file['original_name'],
				'mime_type'         => (string) $file['mime_type'],
				'file_size'         => (int) $file['file_size'],
				'width'             => $metadata['width'] ?? null,
				'height'            => $metadata['height'] ?? null,
				'source_item_title' => (string) $file['source_item_title'],
				'usage_count'       => $usage[ItemFileModel::objectKey(
					(string) $file['disk'],
					(string) $file['path']
				)] ?? 1,
			];
		}

		return [
			'media'   => $media,
			'pager'   => $pager,
			'keyword' => $keyword,
		];
	}
}