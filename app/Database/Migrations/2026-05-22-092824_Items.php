<?php

/**
 * Create items table.
 *
 * Stores repository items and their metadata.
 */

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class Items extends BaseMigration
{
	public function up()
	{
		$this->forge->addField([
			'id' => [
				'type'           => 'BIGINT',
				'unsigned'       => true,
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
				'null'     => true,
			],

			'created_by' => [
				'type'     => 'INT',
				'unsigned' => true,
				'null'     => false,
			],

			'owner_id' => [
				'type'     => 'INT',
				'unsigned' => true,
				'null'     => false,
			],

			'title' => [
				'type'       => 'VARCHAR',
				'constraint' => 500,
				'null'       => false,
			],

			'description' => [
				'type'       => 'VARCHAR',
				'constraint' => 255,
				'null'       => true,
			],

			'slug' => [
				'type'		=> 'VARCHAR',
				'constraint'=> 255,
				'null'		=> false,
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
				'default'    => 'draft',
			],

			'creator' => [
				'type'       => 'VARCHAR',
				'constraint' => 255,
				'null'       => true,
			],

			// Locked items cannot be changed by own-scope users (Author).
			'is_locked' => [
				'type'    => 'BOOLEAN',
				'default' => false,
				'null'    => false,
			],

			'metadata_schema' => [
				'type'       => 'VARCHAR',
				'constraint' => 100,
				'null'       => true,
			],			

			'metadata' => [
				'type' => 'JSON',
				'null' => true,
			],

			'metadata_version' => [
				'type'       => 'SMALLINT',
				'unsigned'   => true,
				'default'    => 1,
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

		$this->forge->addUniqueKey('ulid');
		$this->forge->addUniqueKey('slug');
		
		$this->forge->addKey('collection_id');
		$this->forge->addKey('created_by');
		$this->forge->addKey('owner_id');
		$this->forge->addKey('item_type');
		$this->forge->addKey('item_date');
		$this->forge->addKey('creator');
		$this->forge->addKey('metadata_schema');

		// Foreign key to collections
		$this->forge->addForeignKey(
			'collection_id',
			'collections',
			'id',
			'RESTRICT',
			'CASCADE',
			'fk_items_collection'
		);

		$this->forge->createTable('items', false, $this->mysqlEngineAttributes());

		// CHECK constraint for item status
		$this->db->query("
			ALTER TABLE items
			ADD CONSTRAINT chk_items_status
			CHECK (
				status IN (
					'draft',
					'published',
					'archived'
				)
			)
		");

		// CHECK constraint for metadata version
		$this->db->query("
			ALTER TABLE items
			ADD CONSTRAINT chk_items_metadata_version
			CHECK (metadata_version > 0)
		");

		// FK to users (Shield) moved to AddUserForeignKeys migration
	}

	public function down()
	{
		$this->forge->dropTable('items', true);
	}
}
