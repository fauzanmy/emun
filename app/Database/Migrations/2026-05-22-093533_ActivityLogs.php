<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ActivityLogs extends Migration
{
	public function up()
	{
		$this->forge->addField([
			'id' => [
				'type'           => 'BIGINT',
				'auto_increment' => true,
			],
			'user_id' => [
				'type' => 'INT',
				'null' => true,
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
				'type' => 'BIGINT',
				'null' => true,
			],
			'meta' => [
				'type' => 'JSONB',
				'null' => true,
			],
			'created_at' => [
				'type' => 'TIMESTAMP',
				'null' => true,
			],
		]);

		$this->forge->addPrimaryKey('id');
		
			$this->forge->addKey('user_id');
			$this->forge->addKey('action');
			$this->forge->addKey('entity_type');
			$this->forge->addKey('entity_id');
			$this->forge->addKey('created_at');

		$this->forge->createTable('activity_logs');

		// GIN index untuk meta JSONB
		$this->db->query('
			CREATE INDEX idx_activity_logs_meta
			ON activity_logs USING GIN (meta)
			WHERE meta IS NOT NULL
		');

		// FK ke users — SET NULL karena user bisa dihapus
		$this->db->query('
			ALTER TABLE activity_logs
			ADD CONSTRAINT fk_activity_logs_user
			FOREIGN KEY (user_id) REFERENCES users(id)
			ON DELETE SET NULL
		');
	}

	public function down()
	{
		$this->forge->dropTable('activity_logs');
	}
}
