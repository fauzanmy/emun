<?php

/**
 * Create collections table.
 *
 * Repository hierarchy container.
 * Supports nested collections via self-reference parent_id.
 */

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class Collections extends Migration
{
	public function up()
	{
		$this->forge->addField([
			'id' => [
				'type'           => 'INT',
				'auto_increment' => true,
			],
			'parent_id' => [
				'type' => 'INT',
				'null' => true,
			],
			'created_by' => [
				'type' => 'INT',
				'null' => false,
			],
			'name' => [
				'type'       => 'VARCHAR',
				'constraint' => 200,
				'null'       => false,
			],
			'slug' => [
				'type'       => 'VARCHAR',
				'constraint' => 200,
				'null'       => false,
			],
			'description' => [
				'type' => 'TEXT',
				'null' => true,
			],
			'visibility' => [
				'type'       => 'VARCHAR',
				'constraint' => 20,
				'null'       => false,
				'default'    => 'private',
			],
			'sort_order' => [
				'type'    => 'INT',
				'null'    => false,
				'default' => 0,
			],
			'created_at' => [
				'type' => 'TIMESTAMP',
				'null' => true,
			],
			'updated_at' => [
				'type' => 'TIMESTAMP',
				'null' => true,
			],
			'deleted_at' => [
				'type' => 'TIMESTAMP',
				'null' => true,
			],
		]);

		$this->forge->addPrimaryKey('id');
		$this->forge->addUniqueKey('slug');
		$this->forge->addKey('parent_id');
		$this->forge->addKey('created_by');
		$this->forge->addKey('visibility');

		$this->forge->createTable('collections');

		$this->db->query("
			ALTER TABLE collections
			ADD CONSTRAINT chk_collections_visibility
			CHECK (visibility IN ('private', 'internal', 'public'))
		");

		$this->db->query('
			ALTER TABLE collections
			ADD CONSTRAINT fk_collections_parent
			FOREIGN KEY (parent_id) REFERENCES collections(id)
			ON DELETE RESTRICT
		');

		$this->db->query('
			ALTER TABLE collections
			ADD CONSTRAINT fk_collections_created_by
			FOREIGN KEY (created_by) REFERENCES users(id)
			ON DELETE RESTRICT
		');
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS collections CASCADE');
	}
}
