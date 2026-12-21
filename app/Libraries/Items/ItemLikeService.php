<?php

declare(strict_types=1);

namespace App\Libraries\Items;

use App\Models\ItemCounterModel;
use App\Models\ItemModel;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Likes for publicly visible items.
 *
 * Signed-in users: one row per user in `item_likes`, so a user can like an
 * item once and unlike it later. The counter moves only when that row is
 * actually added or removed.
 *
 * Guests: no record is kept (guest pages are cached and session-free).
 * A guest like or unlike only moves `item_counters.like_count`; the page
 * remembers the guest's choice in the browser.
 *
 * `like_count` is therefore the sum of user and guest likes, not the number
 * of `item_likes` rows.
 */
class ItemLikeService
{
	private BaseConnection $db;

	private ItemCounterModel $counters;

	public function __construct(?BaseConnection $db = null, ?ItemCounterModel $counters = null)
	{
		$this->db       = $db ?? db_connect();
		$this->counters = $counters ?? new ItemCounterModel();
	}

	/**
	 * Whether the item can be liked: published, in a public collection,
	 * not deleted (the same rules as public listings).
	 */
	public function isLikeable(int $itemId): bool
	{
		$itemModel = new ItemModel();

		$builder = $itemModel
			->select('items.id')
			->join('collections', 'collections.id = items.collection_id')
			->where('items.id', $itemId);

		$itemModel->scopePublic($builder);

		return $builder->first() !== null;
	}

	public function hasLiked(int $itemId, int $userId): bool
	{
		return $this->db->table('item_likes')
			->where('item_id', $itemId)
			->where('user_id', $userId)
			->countAllResults() > 0;
	}

	/**
	 * Adds a like. A signed-in user who already liked the item changes nothing.
	 */
	public function like(int $itemId, ?int $userId): void
	{
		if ($userId === null) {
			$this->counters->incrementLike($itemId);

			return;
		}

		$this->db->transStart();

		if ($this->insertUserLike($itemId, $userId)) {
			$this->counters->incrementLike($itemId);
		}

		$this->db->transComplete();
	}

	/**
	 * Removes a like. A signed-in user who has not liked the item changes nothing.
	 */
	public function unlike(int $itemId, ?int $userId): void
	{
		if ($userId === null) {
			$this->counters->decrementLike($itemId);

			return;
		}

		$this->db->transStart();

		$this->db->table('item_likes')
			->where('item_id', $itemId)
			->where('user_id', $userId)
			->delete();

		if ($this->db->affectedRows() > 0) {
			$this->counters->decrementLike($itemId);
		}

		$this->db->transComplete();
	}

	public function count(int $itemId): int
	{
		$counter = $this->counters->find($itemId);

		return (int) ($counter['like_count'] ?? 0);
	}

	/**
	 * Inserts the user's like row, ignoring a duplicate.
	 *
	 * @return bool Whether a new row was added.
	 */
	private function insertUserLike(int $itemId, int $userId): bool
	{
		$driver = $this->db->DBDriver;
		$table  = $this->db->protectIdentifiers('item_likes', true);

		if ($driver === 'MySQLi') {
			$sql = "INSERT IGNORE INTO {$table} (item_id, user_id, created_at) VALUES (?, ?, ?)";
		} elseif ($driver === 'Postgre') {
			$sql = "INSERT INTO {$table} (item_id, user_id, created_at) VALUES (?, ?, ?)
				ON CONFLICT (item_id, user_id) DO NOTHING";
		} else {
			throw new RuntimeException('Unsupported database driver for item likes: ' . $driver);
		}

		$this->db->query($sql, [$itemId, $userId, date('Y-m-d H:i:s')]);

		return $this->db->affectedRows() > 0;
	}
}
