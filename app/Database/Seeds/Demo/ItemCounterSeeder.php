<?php

namespace App\Database\Seeds\Demo;

use CodeIgniter\Database\Seeder;
use CodeIgniter\CLI\CLI;
use Faker\Factory;

class ItemCounterSeeder extends Seeder
{
	public function run()
	{
		$faker = Factory::create('id_ID');
		$items = $this->db->table('items')->select('id')->get()->getResultArray();

		if (empty($items)) return;

		$batch = [];
		foreach ($items as $item) {
			$views = $faker->numberBetween(50, 2000);
			$downloads = $faker->numberBetween(5, (int)($views / 2));
			$likes = $faker->numberBetween(0, (int)($views / 4));

			$batch[] = [
				'item_id'        => $item['id'],
				'view_count'     => $views,
				'download_count' => $downloads,
				'like_count'     => $likes,
				'updated_at'     => date('Y-m-d H:i:s'),
			];
		}

		$this->db->table('item_counters')->insertBatch($batch);
		CLI::write(sprintf('  ↳ Demo ItemCounterSeeder : Counters mapped for %d items.', count($batch)), 'green');
	}
}
