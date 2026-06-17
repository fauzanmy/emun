<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use CodeIgniter\CLI\CLI;

class DatabaseSeeder extends Seeder
{
	public function run()
	{
		CLI::write('=============================================', 'yellow');
		CLI::write('     STARTING CORE DATABASE SEEDING ROUTINE  ', 'yellow');
		CLI::write('=============================================', 'yellow');

		// Jalankan seeder secara berurutan demi menjaga integritas Foreign Key
		$this->call('UserSeeder');
		$this->call('CollectionSeeder');
		$this->call('ItemSeeder');

		CLI::newLine();
		CLI::write('=============================================', 'green');
		CLI::write('  ✓ MASTER DATABASE SEEDING COMPLETED IN FULL', 'green');
		CLI::write('=============================================', 'green');
		CLI::newLine();
	}
}
