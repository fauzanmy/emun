<?php
/**
 * Items Migration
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
				'auto_increment' => true,
			],
			'ulid' => [
				'type'       => 'CHAR',
				'constraint' => 26,
				'null'       => false,
			],
			'collection_id' => [
				'type' => 'INT',
				'null' => false,
			],
			'uploaded_by' => [
				'type' => 'INT',
				'null' => false,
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
				'type'    => 'JSONB',
				'null'    => false,
				'default' => '{}',
			],
			'metadata_version' => [
				'type'    => 'SMALLINT',
				'null'    => false,
				'default' => 1,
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
		$this->forge->addUniqueKey('ulid');
		
		$this->forge->addKey('collection_id');
			$this->forge->addKey('uploaded_by');
			$this->forge->addKey('item_type');
			$this->forge->addKey('item_date');
			$this->forge->addKey('creator');

		$this->forge->createTable('items');
		
		// JSONB default
			$this->db->query("
			ALTER TABLE items
			ALTER COLUMN metadata SET DEFAULT '{}'::jsonb
			");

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

		// GIN index untuk metadata JSONB
		$this->db->query('
			CREATE INDEX idx_items_metadata
			ON items USING GIN (metadata)
		');

		// FK ke collections
		$this->db->query('
			ALTER TABLE items
			ADD CONSTRAINT fk_items_collection
			FOREIGN KEY (collection_id) REFERENCES collections(id)
			ON DELETE RESTRICT
		');

		// FK ke users (Shield)
		$this->db->query('
			ALTER TABLE items
			ADD CONSTRAINT fk_items_uploaded_by
			FOREIGN KEY (uploaded_by) REFERENCES users(id)
			ON DELETE RESTRICT
		');
	}

	public function down()
	{
		$this->forge->dropTable('items');
	}
}
