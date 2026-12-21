<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ItemCounterModel extends Model
{
	protected $table = 'item_counters';

	protected $primaryKey = 'item_id';

	protected $returnType = 'array';

	protected $allowedFields = [
		'item_id',
		'view_count',
		'download_count',
		'like_count',
		'updated_at',
	];

	protected $useTimestamps = false;

	public function ensureExists(int $itemId): void
	{
		$driver = $this->db->DBDriver;
		$table  = $this->db->protectIdentifiers($this->table);
		$now    = date('Y-m-d H:i:s');

		if ($driver === 'MySQLi') {
			$sql = "
				INSERT IGNORE INTO {$table}
					(item_id, view_count, download_count, like_count, updated_at)
				VALUES (?, 0, 0, 0, ?)
			";
		} elseif ($driver === 'Postgre') {
			$sql = "
				INSERT INTO {$table}
					(item_id, view_count, download_count, like_count, updated_at)
				VALUES (?, 0, 0, 0, ?)
				ON CONFLICT (item_id) DO NOTHING
			";
		} else {
			throw new \RuntimeException(
				'Unsupported database driver for item counters: ' . $driver
			);
		}

		$this->db->query($sql, [$itemId, $now]);
	}

	public function incrementView(int $itemId): void
	{
		$this->ensureExists($itemId);

		$this->builder()
			->set(
				'view_count',
				'view_count + 1',
				false
			)
			->set(
				'updated_at',
				date('Y-m-d H:i:s')
			)
			->where('item_id', $itemId)
			->update();
	}

	public function incrementLike(int $itemId): void
	{
		$this->ensureExists($itemId);

		$this->builder()
			->set('like_count', 'like_count + 1', false)
			->set('updated_at', date('Y-m-d H:i:s'))
			->where('item_id', $itemId)
			->update();
	}

	/**
	 * Lowers the like count by one, never below zero.
	 */
	public function decrementLike(int $itemId): void
	{
		$this->ensureExists($itemId);

		$this->builder()
			->set('like_count', 'like_count - 1', false)
			->set('updated_at', date('Y-m-d H:i:s'))
			->where('item_id', $itemId)
			->where('like_count >', 0)
			->update();
	}

	public function incrementDownload(int $itemId): void
	{
		$this->ensureExists($itemId);

		$this->builder()
			->set(
				'download_count',
				'download_count + 1',
				false
			)
			->set(
				'updated_at',
				date('Y-m-d H:i:s')
			)
			->where('item_id', $itemId)
			->update();
	}
}
