<?php

declare(strict_types=1);

namespace App\Libraries\Media;

use App\Libraries\Thumbnails\ThumbnailAccessService;
use App\Libraries\Thumbnails\ThumbnailService;
use App\Libraries\Thumbnails\ThumbnailUrlResolver;
use App\Models\ItemFileModel;
use CodeIgniter\Pager\Pager;

/**
 * The Media Gallery catalog: thumbnail assets the current user may see.
 *
 * One entry per asset (one object path), however many items use it. An
 * asset is listed only when ThumbnailAccessService would let the user read
 * it, so neither the Gallery nor the picker can reveal private or other
 * people's authenticated media. Item titles are never shown, because the
 * user may not be allowed to see those items.
 */
class MediaGallery
{
	private ThumbnailAccessService $access;
	private ThumbnailUrlResolver $resolver;

	public function __construct(?ThumbnailAccessService $access = null, ?ThumbnailUrlResolver $resolver = null)
	{
		$this->access   = $access ?? new ThumbnailAccessService();
		$this->resolver = $resolver ?? new ThumbnailUrlResolver();
	}

	/**
	 * @return array{media: list<array<string, mixed>>, pager: Pager}
	 */
	public function page(object $user, string $keyword, int $perPage): array
	{
		$model = new ItemFileModel();

		$model
			->select('MIN(item_files.id) AS id, item_files.path AS path', false)
			->where('item_files.kind', ThumbnailService::KIND);

		if (! $user->can(ThumbnailAccessService::PERMISSION_MANAGE_ALL)) {
			$owner = $model->db->DBDriver === 'Postgre'
				? "item_files.metadata::jsonb ->> 'owner_id'"
				: "JSON_UNQUOTE(JSON_EXTRACT(item_files.metadata, '$.owner_id'))";

			$model->groupStart()
				->whereIn('item_files.access', [ThumbnailService::ACCESS_PUBLIC, ThumbnailService::ACCESS_AUTHENTICATED])
				->orGroupStart()
					->where('item_files.access', ThumbnailService::ACCESS_PRIVATE)
					->where($owner . ' = ' . $model->db->escape((string) ($user->id ?? 0)), null, false)
				->groupEnd()
			->groupEnd();
		}

		if ($keyword !== '') {
			$model->like('item_files.original_name', $keyword, 'both', null, true);
		}

		$groups = $model
			->groupBy('item_files.path')
			->orderBy('MIN(item_files.id)', 'DESC', false)
			->paginate($perPage);

		$pager = $model->pager;

		$ids = array_map(static fn (array $group): int => (int) $group['id'], $groups);

		if ($ids === []) {
			return ['media' => [], 'pager' => $pager];
		}

		$rows  = array_column((new ItemFileModel())->whereIn('id', $ids)->findAll(), null, 'id');
		$usage = $this->usage(array_column($rows, 'path'));
		$media = [];

		foreach ($ids as $id) {
			if (isset($rows[$id])) {
				$media[] = $this->card($rows[$id], $user, $usage[(string) $rows[$id]['path']] ?? 0);
			}
		}

		return ['media' => $media, 'pager' => $pager];
	}

	/**
	 * One asset by the id of any of its rows, or null when it does not
	 * exist or the user may not see it (the two look the same).
	 *
	 * @return array<string, mixed>|null
	 */
	public function find(int $id, object $user): ?array
	{
		$row = (new ItemFileModel())->find($id);

		if (
			$row === null
			|| ($row['kind'] ?? '') !== ThumbnailService::KIND
			|| $this->access->decide($row, $user) !== ThumbnailAccessService::ALLOW
		) {
			return null;
		}

		$usage = $this->usage([(string) $row['path']]);

		$card = $this->card($row, $user, $usage[(string) $row['path']] ?? 0);

		// Like every "all" permission, media.manage.all is not bound by item locks.
		$card['locked'] = ! $user->can(ThumbnailAccessService::PERMISSION_MANAGE_ALL)
			&& $this->usedByLockedItem($card['path']);

		return $card;
	}

	/**
	 * Whether a locked item uses the asset. Changing or deleting an asset
	 * affects every item that uses it, so one locked item is enough. Items
	 * in the trash count too, because they can be restored.
	 */
	private function usedByLockedItem(string $path): bool
	{
		return db_connect()->table('item_files')
			->join('items', 'items.id = item_files.item_id')
			->where('item_files.kind', ThumbnailService::KIND)
			->where('item_files.path', $path)
			->where('items.is_locked', true)
			->countAllResults() > 0;
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	public function card(array $row, object $user, int $activeItems): array
	{
		$metadata = ItemFileModel::decodeMetadata($row['metadata'] ?? null);

		return [
			'id'          => (int) $row['id'],
			'path'        => (string) $row['path'],
			'name'        => (string) $row['original_name'],
			'access'      => $this->access->accessOf($row),
			'source'      => (string) ($metadata['source'] ?? ThumbnailService::SOURCE_GENERATED),
			'width'       => $this->resolver->dimension($row, 'large', 'width'),
			'height'      => $this->resolver->dimension($row, 'large', 'height'),
			'url'         => $this->resolver->url($row, 'small') ?? '',
			'usage_count' => $activeItems,
			'can_manage'  => $this->access->canManage($row, $user),
		];
	}

	/**
	 * Active (not deleted) items that use each asset.
	 *
	 * @param list<string> $paths
	 * @return array<string, int>
	 */
	private function usage(array $paths): array
	{
		if ($paths === []) {
			return [];
		}

		$db = db_connect();

		$result = $db->table('item_files')
			->select('item_files.path AS path, COUNT(DISTINCT items.id) AS total', false)
			->join('items', 'items.id = item_files.item_id AND items.deleted_at IS NULL', 'left')
			->where('item_files.kind', ThumbnailService::KIND)
			->whereIn('item_files.path', $paths)
			->groupBy('item_files.path')
			->get()
			->getResultArray();

		$counts = [];

		foreach ($result as $row) {
			$counts[(string) $row['path']] = (int) $row['total'];
		}

		return $counts;
	}
}
