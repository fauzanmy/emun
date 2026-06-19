<?php

/**
 * Create tags table.
 *
 * Stores reusable tags for item classification.
 */

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class Tags extends BaseMigration
{
	public function up()
	{
		$this->forge->addField([
			'id' => [
				'type'           => 'BIGINT',
				'unsigned'       => true,
				'auto_increment' => true,
			],

			'name' => [
				'type'       => 'VARCHAR',
				'constraint' => 100,
				'null'       => false,
			],

			'slug' => [
				'type'       => 'VARCHAR',
				'constraint' => 120,
				'null'       => false,
			],

			'created_at' => [
				'type' => 'DATETIME',
				'null' => true,
			],
		]);

		$this->forge->addPrimaryKey('id');

		$this->forge->addUniqueKey('name');
		$this->forge->addUniqueKey('slug');


		$this->forge->createTable('tags', false, $this->mysqlEngineAttributes());
	}

	public function down()
	{
		$this->forge->dropTable('tags', true);
	}
}