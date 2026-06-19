<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use CodeIgniter\CLI\CLI;

class DatabaseSeeder extends Seeder
{
	public function run()
	{
		CLI::write('=============================================', 'white', 'blue');
		CLI::write('     STARTING MODULAR DATABASE SEEDING ROUTINE', 'white', 'blue');
		CLI::write('=============================================', 'white', 'blue');

		// 1. Core Data (Wajib dieksekusi berurutan)
		CLI::write("\n[1/2] Seeding Core Platform Data...", 'yellow');
		$this->call('App\Database\Seeds\Core\UserSeeder');
		$this->call('App\Database\Seeds\Core\CollectionSeeder');
		$this->call('App\Database\Seeds\Core\TagSeeder');

		// 2. Demo Data (Bergantung penuh pada ketersediaan Core Data)
		CLI::write("\n[2/2] Seeding Demo Content & Analytics Data...", 'yellow');
		$this->call('App\Database\Seeds\Demo\ItemSeeder');
		$this->call('App\Database\Seeds\Demo\ItemFileSeeder');
		$this->call('App\Database\Seeds\Demo\ItemCounterSeeder');
		$this->call('App\Database\Seeds\Demo\ItemLikeSeeder');
		$this->call('App\Database\Seeds\Demo\ItemEventSeeder');
		$this->call('App\Database\Seeds\Demo\ItemPermissionSeeder');
		$this->call('App\Database\Seeds\Demo\ItemTagSeeder');

		// Global System Settings Seeder
		$this->db->table('settings')->ignore()->insertBatch([
			['class' => 'System', 'key' => 'allow_downloads', 'value' => '1', 'type' => 'boolean', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')],
			['class' => 'System', 'key' => 'maintenance_mode', 'value' => '0', 'type' => 'boolean', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]
		]);

		CLI::newLine();
		CLI::write('=============================================', 'green');
		CLI::write('  ✓ MASTER DATABASE SEEDING COMPLETED IN FULL', 'green');
		CLI::write('=============================================', 'green');
		CLI::newLine();
	}
}
