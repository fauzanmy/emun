<?php

namespace App\Database\Seeds\Demo;

use CodeIgniter\Database\Seeder;
use CodeIgniter\CLI\CLI;
use Faker\Factory;

class ItemFileSeeder extends Seeder
{
	public function run()
	{
		$faker = Factory::create('id_ID');
		$items = $this->db->table('items')->select('id')->get()->getResultArray();

		if (empty($items)) return;

		$batch = [];
		foreach ($items as $item) {
			$ext = $faker->fileExtension;
			$batch[] = [
				'item_id'       => $item['id'],
				'kind'          => 'original',
				'original_name' => $faker->word . '.' . $ext,
				'stored_name'   => $faker->md5 . '.' . $ext,
				'is_primary'    => 1,
				'disk'          => 'local',
				'path'          => 'storage/uploads/' . date('Ym'),
				'mime_type'     => $faker->mimeType,
				'extension'     => $ext,
				'file_size'     => $faker->numberBetween(10240, 51200000),
				'checksum'      => $faker->sha256,
				'created_at'    => date('Y-m-d H:i:s'),
			];
		}

		$this->db->table('item_files')->insertBatch($batch);
		CLI::write(sprintf('  ↳ Demo ItemFileSeeder : %d files generated.', count($batch)), 'green');
	}
}
