<?php

/**
 * Create items table.
 *
 * Stores repository items.
 *
 */

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class Items extends Migration
{
	public function up()
	{
		$this->forge->addField([
			'id' => [
				'type'           => 'BIGINT',
				'unsigned' => true,
				'auto_increment' => true,
			],
			'ulid' => [
				'type'       => 'CHAR',
				'constraint' => 26,
				'null'       => false,
			],
			'collection_id' => [
				'type'     => 'BIGINT',
				'unsigned' => true,
				'null'     => false,
			],
			'uploaded_by' => [
				'type'     => 'BIGINT',
				'unsigned' => true,
				'null'     => false,
			],
			'title' => [
				'type'       => 'VARCHAR',
				'constraint' => 500,
				'null'       => false,
			],
			'item_type' => [
				'type'       => 'VARCHAR',
				'constraint' => 50,
				'null'       => false,
			],
			'item_date' => [
				'type' => 'DATE',
				'null' => true,
			],
			'status' => [
				'type'       => 'VARCHAR',
				'constraint' => 20,
				'null'       => false,
				'default'    => 'draft',
			],
			'creator' => [
				'type'       => 'VARCHAR',
				'constraint' => 255,
				'null'       => true,
			],
			'metadata' => [
				'type'    => 'JSON',
				'null'    => true,
			],
			'metadata_version' => [
				'type'    => 'SMALLINT',
				'null'    => false,
				'default' => 1,
			],
			'created_at' => [
				'type' => 'DATETIME',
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
		$this->forge->addUniqueKey('ulid');
		
		$this->forge->addKey('collection_id');
			$this->forge->addKey('uploaded_by');
			$this->forge->addKey('item_type');
			$this->forge->addKey('item_date');
			$this->forge->addKey('creator');

		$attributes = [
			'ENGINE' => 'InnoDB',
		];

		$this->forge->createTable('items', false, $attributes);

		// CHECK constraints
		$this->db->query("
			ALTER TABLE items
			ADD CONSTRAINT chk_items_status
			CHECK (status IN ('draft', 'published', 'archived'))
		");

		$this->db->query("
			ALTER TABLE items
			ADD CONSTRAINT chk_items_metadata_version
			CHECK (metadata_version > 0)
		");

		$this->db->query('
			CREATE INDEX idx_items_metadata
		');

		// FK to collections
		$this->db->query('
			ALTER TABLE items
			ADD CONSTRAINT fk_items_collection
			FOREIGN KEY (collection_id) REFERENCES collections(id)
			ON DELETE RESTRICT
		');

		// FK to users (Shield) move to AddUserForeignKeys migration

	}

	public function down()
	{
		$this->forge->dropTable('items');
	}
}
