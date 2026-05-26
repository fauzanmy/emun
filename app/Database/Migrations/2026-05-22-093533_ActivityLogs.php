<?php

/**
 * Create activity_logs table.
 *
 * Stores system activity logs and audit trails
 * for repository actions.
 */

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ActivityLogs extends Migration
{
	public function up()
	{
		$this->forge->addField([
			'id' => [
				'type'           => 'BIGINT',
				'unsigned'       => true,
				'auto_increment' => true,
			],

			// FK to users is installed later
			'user_id' => [
				'type'     => 'BIGINT',
				'unsigned' => true,
				'null'     => true,
			],

			'ip_address' => [
				'type'       => 'VARCHAR',
				'constraint' => 45,
				'null'       => true,
			],

			'user_agent' => [
				'type'       => 'VARCHAR',
				'constraint' => 500,
				'null'       => true,
			],

			'action' => [
				'type'       => 'VARCHAR',
				'constraint' => 50,
				'null'       => false,
			],

			'entity_type' => [
				'type'       => 'VARCHAR',
				'constraint' => 50,
				'null'       => true,
			],

			'entity_id' => [
				'type'     => 'BIGINT',
				'unsigned' => true,
				'null'     => true,
			],

			'meta' => [
				'type' => 'JSON',
				'null' => true,
			],

			'created_at' => [
				'type' => 'DATETIME',
				'null' => true,
			],
		]);

		$this->forge->addPrimaryKey('id');

		$this->forge->addKey('user_id');
		$this->forge->addKey('action');
		$this->forge->addKey('entity_type');
		$this->forge->addKey('entity_id');
		$this->forge->addKey('created_at');

		$attributes = [
			'ENGINE' => 'InnoDB',
		];

		$this->forge->createTable('activity_logs', false, $attributes);

		// FK to users (Shield) move to AddUserForeignKeys migration
	}

	public function down()
	{
		$this->forge->dropTable('activity_logs', true);
	}
}