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
		$counter = $this->find($itemId);

		if ($counter !== null) {
			return;
		}

		$this->insert([
			'item_id'        => $itemId,
			'view_count'     => 0,
			'download_count' => 0,
			'like_count'     => 0,
			'updated_at'     => date('Y-m-d H:i:s'),
		]);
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
