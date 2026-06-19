<?php

namespace App\Database\Seeds\Demo;

use CodeIgniter\Database\Seeder;
use CodeIgniter\CLI\CLI;
use Faker\Factory;

class ItemEventSeeder extends Seeder
{
	public function run()
	{
		$faker = Factory::create('id_ID');
		$items = $this->db->table('items')->select('id')->get()->getResultArray();
		$allUserIds = array_column($this->db->table('users')->select('id')->get()->getResultArray(), 'id') ?: [1];

		if (empty($items)) return;

		$batch = [];
		foreach ($items as $item) {
			$eventLoopCount = $faker->numberBetween(1, 4);
			for ($e = 0; $e < $eventLoopCount; $e++) {
				$batch[] = [
					'item_id'    => $item['id'],
					'user_id'    => $faker->boolean(70) ? $allUserIds[array_rand($allUserIds)] : null,
					'session_id' => $faker->md5,
					'event_type' => $faker->randomElement(['view', 'view', 'download']),
					'ip_address' => $faker->ipv4,
					'user_agent' => $faker->userAgent,
					'referer'    => $faker->url,
					'created_at' => date('Y-m-d H:i:s'),
				];
			}
		}

		$this->db->table('item_events')->insertBatch($batch);
		CLI::write(sprintf('  ↳ Demo ItemEventSeeder : %d visual access logs stored.', count($batch)), 'green');
	}
}
