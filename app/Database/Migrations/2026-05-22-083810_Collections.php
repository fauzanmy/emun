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
				'type'           => 'BIGINT',
				'unsigned'       => true,
				'auto_increment' => true,
			],

			'parent_id' => [
				'type'     => 'BIGINT',
				'unsigned' => true,
				'null'     => true,
			],

			// FK to users is installed later
			'created_by' => [
				'type'     => 'BIGINT',
				'unsigned' => true,
				'null'     => false,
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
				'default'    => 'private',
			],

			'sort_order' => [
				'type'       => 'INT',
				'unsigned'   => true,
				'default'    => 0,
			],

			'created_at' => [
				'type' => 'DATETIME',
				'null' => true,
			],

			'updated_at' => [
				'type' => 'DATETIME',
				'null' => true,
			],

			'deleted_at' => [
				'type' => 'DATETIME',
				'null' => true,
			],
		]);

		$this->forge->addPrimaryKey('id');

		$this->forge->addUniqueKey('slug');

		$this->forge->addKey('parent_id');
		$this->forge->addKey('created_by');
		$this->forge->addKey('visibility');

		$attributes = [
			'ENGINE' => 'InnoDB',
		];

		$this->forge->createTable('collections', false, $attributes);

		// CHECK constraint
		$this->db->query("
			ALTER TABLE collections
			ADD CONSTRAINT chk_collections_visibility
			CHECK (visibility IN ('private', 'internal', 'public'))
		");

		// Self-reference FK
		$this->db->query("
			ALTER TABLE collections
			ADD CONSTRAINT fk_collections_parent
			FOREIGN KEY (parent_id)
			REFERENCES collections(id)
			ON DELETE RESTRICT
		");

		// FK to users (Shield) move to AddUserForeignKeys migration
	}

	public function down()
	{
		$this->forge->dropTable('collections', true);
	}
}