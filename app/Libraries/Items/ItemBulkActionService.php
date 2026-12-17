<?php

declare(strict_types=1);

namespace App\Libraries\Items;

use App\Libraries\ItemPolicy;
use App\Libraries\ItemPurger;
use App\Libraries\Metadata\MetadataService;
use App\Models\CollectionModel;
use App\Models\ItemModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Runs the dashboard bulk actions on items, and the permission- and
 * scope-checked permanent delete that single and bulk force delete share.
 *
 * Results are returned as a flash level and message; the controller only
 * redirects. A missing action permission or view scope throws a 404, as
 * the controller did before.
 */
final class ItemBulkActionService
{
	/**
	 * Each bulk action and the permission it requires.
	 */
	public const ACTION_PERMISSIONS = [
		'restore'      => 'items.restore',
		'publish'      => 'items.publish',
		'archive'      => 'items.unpublish',
		'delete'       => 'items.delete',
		'force_delete' => 'items.force_delete',
	];

	private const SUCCESS_MESSAGES = [
		'restore' => 'Items restored.',
		'publish' => 'Items published.',
		'archive' => 'Items archived.',
		'delete'  => 'Items deleted.',
	];

	private ItemPolicy $policy;
	private CollectionModel $collections;

	public function __construct(
		private ItemPurger $purger,
		private MetadataService $metadata,
		?ItemPolicy $policy = null,
		?CollectionModel $collections = null
	) {
		$this->policy      = $policy ?? new ItemPolicy();
		$this->collections = $collections ?? new CollectionModel();
	}

	/**
	 * Run a bulk action on the submitted item IDs.
	 *
	 * The selection is all or nothing: every item must exist in the
	 * expected state (trashed or not) and in the user's view scope.
	 *
	 * @param mixed $submittedIds Raw "items" POST value.
	 *
	 * @return array{level: 'success'|'warning'|'error', message: string}
	 *
	 * @throws PageNotFoundException When the user lacks the action's
	 *                               permission or may not view any item.
	 */
	public function run(string $action, mixed $submittedIds): array
	{
		if (! is_array($submittedIds) || $submittedIds === []) {
			return $this->outcome('error', 'No items selected.');
		}

		if (! isset(self::ACTION_PERMISSIONS[$action])) {
			return $this->outcome('error', 'Invalid bulk action.');
		}

		$this->requirePermission(self::ACTION_PERMISSIONS[$action]);

		$itemIds = $this->normalizeIds($submittedIds);

		if ($itemIds === null) {
			return $this->outcome('error', 'Invalid item selection.');
		}

		if ($itemIds === []) {
			return $this->outcome('error', 'No valid items selected.');
		}

		$items = $this->loadItems($action, $itemIds);

		if (count($items) !== count($itemIds)) {
			return $this->outcome('error', 'One or more selected items are unavailable.');
		}

		if ($action === 'publish') {
			$error = $this->publishError($items);

			if ($error !== null) {
				return $this->outcome('error', $error);
			}
		}

		if ($action === 'force_delete') {
			return $this->forceDelete($itemIds);
		}

		return $this->applyInTransaction($action, $itemIds);
	}

	/**
	 * Permanently delete one trashed item after permission and scope checks.
	 *
	 * Returns false when the user lacks items.force_delete, the item does
	 * not exist or is not in the trash, or the purge fails.
	 *
	 * @throws PageNotFoundException When the item is outside the user's scope.
	 */
	public function purgeTrashed(int $id): bool
	{
		if (! auth()->user()->can('items.force_delete')) {
			return false;
		}

		$item = (new ItemModel())
			->withDeleted()
			->find($id);

		if ($item === null || $item['deleted_at'] === null) {
			return false;
		}

		if (! $this->policy->canView($item)) {
			throw PageNotFoundException::forPageNotFound();
		}

		return $this->purger->purge($id);
	}

	private function requirePermission(string $permission): void
	{
		if (! auth()->user()->can($permission)) {
			throw PageNotFoundException::forPageNotFound();
		}
	}

	/**
	 * Validate submitted IDs as positive integers and drop duplicates.
	 *
	 * @param array<mixed> $submittedIds
	 *
	 * @return list<int>|null Null when any value is not a positive integer.
	 */
	private function normalizeIds(array $submittedIds): ?array
	{
		$itemIds = [];

		foreach ($submittedIds as $value) {
			if (
				! is_scalar($value)
				|| filter_var($value, FILTER_VALIDATE_INT) === false
				|| (int) $value < 1
			) {
				return null;
			}

			$itemIds[] = (int) $value;
		}

		return array_values(array_unique($itemIds));
	}

	/**
	 * Load the selected items in the state the action works on, limited
	 * to the user's view scope.
	 *
	 * @param list<int> $itemIds
	 *
	 * @return list<array<string, mixed>>
	 */
	private function loadItems(string $action, array $itemIds): array
	{
		$model = new ItemModel();

		if (in_array($action, ['restore', 'force_delete'], true)) {
			$model->onlyDeleted();
		}

		if (! $this->policy->scopeViewable($model)) {
			throw PageNotFoundException::forPageNotFound();
		}

		return $model
			->whereIn('id', $itemIds)
			->findAll();
	}

	/**
	 * Check that every item can be published: it needs an existing
	 * collection and metadata valid against its current schema.
	 *
	 * @param list<array<string, mixed>> $items
	 *
	 * @return string|null The first problem found, or null.
	 */
	private function publishError(array $items): ?string
	{
		foreach ($items as $row) {
			$itemId       = (int) $row['id'];
			$collectionId = (int) ($row['collection_id'] ?? 0);

			if ($collectionId < 1 || $this->collections->find($collectionId) === null) {
				return 'Item #' . $itemId . ' has no valid collection and cannot be published.';
			}

			$prepared = $this->metadata->prepare(
				(string) ($row['metadata_schema'] ?? 'general'),
				[],
				$this->metadata->decode($row['metadata'] ?? null),
				true,
				true
			);

			if ($prepared['errors'] !== []) {
				return 'Item #' . $itemId . ' cannot be published: '
					. implode(' ', $prepared['errors']);
			}
		}

		return null;
	}

	/**
	 * Purge each item on its own; one failure does not stop the others.
	 *
	 * @param list<int> $itemIds
	 *
	 * @return array{level: 'success'|'warning', message: string}
	 */
	private function forceDelete(array $itemIds): array
	{
		$deleted = 0;
		$failed  = 0;

		foreach ($itemIds as $id) {
			if ($this->purgeTrashed($id)) {
				$deleted++;
			} else {
				$failed++;
			}
		}

		if ($failed > 0) {
			return $this->outcome(
				'warning',
				$deleted . ' item(s) permanently deleted; ' . $failed . ' deletion(s) failed.'
			);
		}

		return $this->outcome('success', $deleted . ' item(s) permanently deleted.');
	}

	/**
	 * Apply restore, publish, archive or delete to every item in one
	 * transaction; any failure rolls back the whole selection.
	 *
	 * @param list<int> $itemIds
	 *
	 * @return array{level: 'success'|'error', message: string}
	 */
	private function applyInTransaction(string $action, array $itemIds): array
	{
		$db = db_connect();
		$db->transBegin();

		foreach ($itemIds as $id) {
			$itemModel = new ItemModel();

			$result = match ($action) {
				'restore' => $itemModel
					->protect(false)
					->update($id, ['deleted_at' => null]),
				'publish' => $itemModel->update($id, ['status' => 'published']),
				'archive' => $itemModel->update($id, ['status' => 'archived']),
				'delete'  => $itemModel->delete($id),
				default   => false,
			};

			if (! $result) {
				$db->transRollback();

				return $this->outcome('error', 'Bulk action failed.');
			}
		}

		if ($db->transStatus() === false || $db->transCommit() === false) {
			$db->transRollback();

			return $this->outcome('error', 'Bulk action transaction failed.');
		}

		return $this->outcome('success', self::SUCCESS_MESSAGES[$action]);
	}

	/**
	 * @return array{level: string, message: string}
	 */
	private function outcome(string $level, string $message): array
	{
		return ['level' => $level, 'message' => $message];
	}
}
