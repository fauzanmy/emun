<?php

declare(strict_types=1);

namespace App\Libraries\Items;

use App\Models\ItemCounterModel;
use App\Models\ItemModel;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Likes for publicly visible items, in the style of a WordPress post-like
 * plugin. There is no unlike.
 *
 * - Signed-in users: one like per user per item, whatever their address
 *   (unique item_id + user_id in `item_likes`).
 * - Guests: one like per IP address per item, checked among guest rows
 *   (user_id NULL). A signed-in user and a guest on the same address are
 *   counted apart.
 *
 * Every like records the IP address and user agent, so a burst of likes
 * can be traced and removed. `item_counters.like_count` moves only when a
 * new row is added. Likes are a light gimmick, not an exact metric.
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
	 * Whether the item can be liked: published, in a collection
	 * this visitor may read, not deleted (the same rules as public listings).
	 */
	public function isLikeable(int $itemId): bool
	{
		$itemModel = new ItemModel();

		$builder = $itemModel
			->select('items.id')
			->join('collections', 'collections.id = items.collection_id')
			->where('items.id', $itemId);

		$itemModel->scopeVisible($builder);

		return $builder->first() !== null;
	}

	/**
	 * Whether this visitor has liked the item: by user for a signed-in
	 * user, by IP address for a guest.
	 */
	public function hasLiked(int $itemId, ?int $userId, string $ip): bool
	{
		$builder = $this->db->table('item_likes')->where('item_id', $itemId);

		if ($userId !== null) {
			$builder->where('user_id', $userId);
		} else {
			$builder->where('user_id', null)->where('ip_address', $ip);
		}

		return $builder->countAllResults() > 0;
	}

	/**
	 * Adds a like. A visitor who already liked the item changes nothing.
	 */
	public function like(int $itemId, ?int $userId, string $ip, ?string $userAgent): void
	{
		$row = [
			'item_id'    => $itemId,
			'user_id'    => $userId,
			'ip_address' => substr($ip, 0, 45),
			'user_agent' => $userAgent === null || $userAgent === '' ? null : mb_substr($userAgent, 0, 255),
			'created_at' => date('Y-m-d H:i:s'),
		];

		$this->db->transStart();

		$added = $userId !== null
			? $this->insertUserLike($row)
			: $this->insertGuestLike($row);

		if ($added) {
			$this->counters->incrementLike($itemId);
		}

		$this->db->transComplete();
	}

	public function count(int $itemId): int
	{
		$counter = $this->counters->find($itemId);

		return (int) ($counter['like_count'] ?? 0);
	}

	/**
	 * Inserts a signed-in user's like, ignoring a duplicate (unique key).
	 *
	 * @param array<string, mixed> $row
	 *
	 * @return bool Whether a new row was added.
	 */
	private function insertUserLike(array $row): bool
	{
		$driver  = $this->db->DBDriver;
		$table   = $this->db->protectIdentifiers('item_likes', true);
		$columns = '(item_id, user_id, ip_address, user_agent, created_at) VALUES (?, ?, ?, ?, ?)';

		if ($driver === 'MySQLi') {
			$sql = "INSERT IGNORE INTO {$table} {$columns}";
		} elseif ($driver === 'Postgre') {
			$sql = "INSERT INTO {$table} {$columns} ON CONFLICT (item_id, user_id) DO NOTHING";
		} else {
			throw new RuntimeException('Unsupported database driver for item likes: ' . $driver);
		}

		$this->db->query($sql, array_values($row));

		return $this->db->affectedRows() > 0;
	}

	/**
	 * Inserts a guest like unless this address already liked the item.
	 *
	 * Checked here, not by a unique key: two requests at the very same
	 * moment may both be counted, which is acceptable for likes.
	 *
	 * @param array<string, mixed> $row
	 *
	 * @return bool Whether a new row was added.
	 */
	private function insertGuestLike(array $row): bool
	{
		if ($this->hasLiked((int) $row['item_id'], null, (string) $row['ip_address'])) {
			return false;
		}

		return $this->db->table('item_likes')->insert($row) !== false;
	}
}
