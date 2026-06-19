<?php

namespace App\Database\Seeds\Core;

use CodeIgniter\Database\Seeder;
use CodeIgniter\CLI\CLI;
use Faker\Factory;

class TagSeeder extends Seeder
{
	public function run()
	{
		$faker = Factory::create('id_ID');
		$totalTagsCreated = 30;

		for ($i = 0; $i < $totalTagsCreated; $i++) {
			$tagName = $faker->word . ' ' . $faker->unique()->word;
			$tagSlug = url_title($tagName, '-', true);

			$existingTag = $this->db->table('tags')->where('slug', $tagSlug)->get()->getRowArray();

			if (!$existingTag) {
				$this->db->table('tags')->insert([
					'name'       => ucwords($tagName),
					'slug'       => $tagSlug,
					'created_at' => date('Y-m-d H:i:s')
				]);
			}
		}
		CLI::write('  ✓ TagSeeder completed successfully! (30 Core Tags injected)', 'green');
	}
}
