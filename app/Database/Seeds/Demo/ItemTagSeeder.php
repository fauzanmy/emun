<?php

namespace App\Database\Seeds\Demo;

use CodeIgniter\Database\Seeder;
use CodeIgniter\CLI\CLI;

class ItemTagSeeder extends Seeder
{
	public function run()
	{
		$items  = $this->db->table('items')->select('id')->get()->getResultArray();
		$tagIds = array_column($this->db->table('tags')->select('id')->get()->getResultArray(), 'id');

		if (empty($items) || empty($tagIds)) return;

		$batch = [];
		foreach ($items as $item) {
			$randomCount  = rand(1, 3);
			$shuffledTags = $tagIds;
			shuffle($shuffledTags);
			$selectedTags = array_slice($shuffledTags, 0, $randomCount);

			foreach ($selectedTags as $tagId) {
				$batch[] = [
					'item_id' => $item['id'],
					'tag_id'  => $tagId,
				];
			}
		}

		$this->db->table('item_tags')->insertBatch($batch);
		CLI::write(sprintf('  ↳ Demo ItemTagSeeder : %d cross-tags linked with items.', count($batch)), 'green');
	}
}
