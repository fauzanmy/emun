<?php

/**
 * Create item_files table.
 *
 * Stores physical files related to repository items.
 */

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ItemFiles extends BaseMigration
{
	public function up()
	{
		$this->forge->addField([
			'id' => [
				'type'           => 'BIGINT',
				'unsigned'       => true,
				'auto_increment' => true,
			],

			'item_id' => [
				'type'     => 'BIGINT',
				'unsigned' => true,
				'null'     => false,
			],

			'kind' => [
				'type'       => 'VARCHAR',
				'constraint' => 30,
				'default'    => 'original',
			],

			'original_name' => [
				'type'       => 'VARCHAR',
				'constraint' => 255,
				'null'       => false,
			],

			'stored_name' => [
				'type'       => 'VARCHAR',
				'constraint' => 255,
				'null'       => false,
			],

			'is_primary' => [
				'type'    => 'BOOLEAN',
				'default' => false,
			],

			// Access policy. Enforced only for original and attachment files.
			'access' => [
				'type'       => 'VARCHA		// FK to users (Shield) move to AddUserForeignKeys migrationR',
				'constraint' => 20,
				'default'    => 'public',
				'null'       => false,
			],

			'disk' => [
				'type'       => 'VARCHAR',
				'constraint' => 50,
				'default'    => 'local',
			],

			'path' => [
				'type'       => 'VARCHAR',
				'constraint' => 500,
				'null'       => false,
			],

			'mime_type' => [
				'type'       => 'VARCHAR',
				'constraint' => 100,
				'null'       => true,
			],

			'extension' => [
				'type'       => 'VARCHAR',
				'constraint' => 20,
				'null'       => true,
			],

			'file_size' => [
				'type'     => 'BIGINT',
				'unsigned' => true,
				'null'     => true,
			],

			'checksum' => [
				'type'       => 'CHAR',
				'constraint' => 64,
				'null'       => true,
			],

			'metadata' => [
				'type' => 'JSON',
				'null' => true,
			],

			'created_at' => [
				'type' => 'DATETIME',
				'null' => true,
			],
		]);

		$this->forge->addPrimaryKey('id');

		$this->forge->addKey('item_id');
		$this->forge->addKey('kind');
		$this->forge->addKey('checksum');

		// Composite index for physical object identity (path, disk).
		// Non-unique because one physical object may be referenced
		// by multiple item_files records.
		$this->forge->addKey(
			['path', 'disk'],
			false,
			false,
			'idx_item_files_path_disk'
		);

		// Foreign key
		$this->forge->addForeignKey(
			'item_id',
			'items',
			'id',
			'CASCADE',
			'CASCADE',
			'fk_item_files_item'
		);

		$this->forge->createTable('item_files', false, $this->mysqlEngineAttributes());

		// CHECK constraint for file kind
		$this->db->query("
			ALTER TABLE item_files
			ADD CONSTRAINT chk_item_files_kind
			CHECK (
				kind IN (
					'original',
					'thumbnail',
					'attachment'
				)
			)
		");

		// CHECK constraint for file access
		$this->db->query("
			ALTER TABLE item_files
			ADD CONSTRAINT chk_item_files_access
			CHECK (
				access IN (
					'public',
					'authenticated',
					'private'
				)
			)
		");

		// FK to users (Shield) move to AddUserForeignKeys migration
	}

	public function down()
	{
		$this->forge->dropTable('item_files', true);
	}
}