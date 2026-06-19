<?php

namespace App\Database\Seeds\Demo;

use CodeIgniter\Database\Seeder;
use CodeIgniter\CLI\CLI;

class ItemLikeSeeder extends Seeder
{
	public function run()
	{
		$items = $this->db->table('items')->select('id')->get()->getResultArray();
		$allUserIds = array_column($this->db->table('users')->select('id')->get()->getResultArray(), 'id') ?: [1];

		if (empty($items)) return;

		$batch = [];
		foreach ($items as $item) {
			$likesCount = rand(0, min(15, count($allUserIds)));
			if ($likesCount === 0) continue;

			$likedUsers = (array) array_rand(array_flip($allUserIds), $likesCount);
			foreach ($likedUsers as $userId) {
				$batch[] = [
					'item_id'    => $item['id'],
					'user_id'    => $userId,
					'created_at' => date('Y-m-d H:i:s'),
				];
			}
		}

		if (!empty($batch)) {
			$this->db->table('item_likes')->insertBatch($batch);
		}
		CLI::write(sprintf('  ↳ Demo ItemLikeSeeder : %d organic like activities recorded.', count($batch)), 'green');
	}
}
