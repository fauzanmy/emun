<?php

namespace App\Database\Seeds\Demo;

use CodeIgniter\Database\Seeder;
use CodeIgniter\CLI\CLI;
use Faker\Factory;

class ItemPermissionSeeder extends Seeder
{
	public function run()
	{
		$faker = Factory::create('id_ID');
		$items = $this->db->table('items')->select('id')->get()->getResultArray();

		if (empty($items)) return;

		$batch = [];
		foreach ($items as $item) {
			$batch[] = [
				'item_id'      => $item['id'],
				'group_name'   => 'user',
				'can_view'     => 1,
				'can_download' => $faker->boolean(80) ? 1 : 0,
				'created_at'   => date('Y-m-d H:i:s'),
			];
		}

		$this->db->table('item_permissions')->insertBatch($batch);
		CLI::write(sprintf('  ↳ Demo ItemPermissionSeeder : %d restriction parameters set.', count($batch)), 'green');
	}
}
