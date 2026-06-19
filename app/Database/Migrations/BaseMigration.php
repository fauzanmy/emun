<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

abstract class BaseMigration extends Migration
{
	/**
	 * Engine attributes for createTable(), driver-aware.
	 *
	 * MySQL/MariaDB: explicit InnoDB for foreign key support.
	 * PostgreSQL: empty array — engine declarations are MySQL-specific.
	 */
	protected function mysqlEngineAttributes(): array
	{
		return $this->db->DBDriver === 'MySQLi'
			? ['ENGINE' => 'InnoDB']
			: [];
	}
}
